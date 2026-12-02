<?php

namespace App\Services;

use App\Models\MonthlyCheckin;
use App\Models\MonthlyCheckinEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The monthly "how did it feel to be together" ritual.
 *
 * A cycle for month M opens on the first day of M+1. Each partner answers privately; the recap is
 * only unlocked (and the stamp chosen) once both have submitted.
 */
class MonthlyCheckins
{
    public const DUE_HOUR = 10;

    public const SNOOZE_DAYS = [2, 3];

    public const STATE_NONE = 'none';
    public const STATE_DUE = 'due';
    public const STATE_SNOOZED = 'snoozed';
    public const STATE_WAITING = 'waiting';           // I'm done, my partner is not
    public const STATE_PARTNER_DONE = 'partner_done'; // my partner is done, I'm not
    public const STATE_REVEALED = 'revealed';

    public const RESULT_UPDATED = 'updated';
    public const RESULT_WAITING = 'waiting';
    public const RESULT_REVEALED = 'revealed';

    public function __construct(private PushService $push) {}

    /** The month being looked back on right now (last month). */
    public function reflectedPeriod(): string
    {
        return now()->startOfMonth()->subMonth()->format('Y-m');
    }

    /** The month that private notes are being jotted down in right now. */
    public function notePeriod(): string
    {
        return now()->format('Y-m');
    }

    /** Last month's cycle, created on first use (it needs both partners to exist). */
    public function ensureOpen(): ?MonthlyCheckin
    {
        $period = $this->reflectedPeriod();
        $cycle = MonthlyCheckin::where('period', $period)->first();

        if ($cycle || User::count() < 2) {
            return $cycle;
        }

        try {
            $cycle = new MonthlyCheckin;
            $cycle->forceFill([
                'period' => $period,
                'due_at' => now()->startOfMonth()->setTime(self::DUE_HOUR, 0),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            $cycle = MonthlyCheckin::where('period', $period)->first();
        }

        return $cycle;
    }

    /** The newest cycle, opening this month's if it is not there yet. */
    public function current(): ?MonthlyCheckin
    {
        $this->ensureOpen();

        return MonthlyCheckin::orderByDesc('period')->first();
    }

    public function entryFor(MonthlyCheckin $cycle, User $user): MonthlyCheckinEntry
    {
        $keys = ['monthly_checkin_id' => $cycle->id, 'user_id' => $user->id];

        if ($entry = MonthlyCheckinEntry::where($keys)->first()) {
            return $entry;
        }

        try {
            $entry = new MonthlyCheckinEntry;
            $entry->forceFill($keys)->save();
        } catch (UniqueConstraintViolationException) {
            $entry = MonthlyCheckinEntry::where($keys)->firstOrFail();
        }

        return $entry;
    }

    public function stateFor(?MonthlyCheckin $cycle, User $user): string
    {
        if (! $cycle) {
            return self::STATE_NONE;
        }

        if ($cycle->isRevealed()) {
            return self::STATE_REVEALED;
        }

        $mine = $this->entryFor($cycle, $user);
        $theirs = $cycle->entries()->where('user_id', '!=', $user->id)->first();

        return match (true) {
            $mine->isSubmitted() => self::STATE_WAITING,
            (bool) $theirs?->isSubmitted() => self::STATE_PARTNER_DONE,
            $mine->isSnoozed() => self::STATE_SNOOZED,
            default => self::STATE_DUE,
        };
    }

    /** Whether this user has already opened the unlocked recap (it stops being "new"). */
    public function recapSeen(MonthlyCheckin $cycle, User $user): bool
    {
        return $cycle->isRevealed() && $this->entryFor($cycle, $user)->recap_seen_at !== null;
    }

    public function markRecapSeen(MonthlyCheckin $cycle, User $user): void
    {
        MonthlyCheckinEntry::where('monthly_checkin_id', $cycle->id)
            ->where('user_id', $user->id)
            ->whereNull('recap_seen_at')
            ->update(['recap_seen_at' => now()]);
    }

    /** Autosave of an unfinished form. Never visible to anyone but the author. */
    public function saveDraft(MonthlyCheckin $cycle, User $user, array $answers): MonthlyCheckinEntry
    {
        $entry = $this->entryFor($cycle, $user);
        $entry->fill($answers)->save();

        return $entry;
    }

    /**
     * Hands in the answers. Only the first submission notifies the partner; later edits (allowed until
     * the recap unlocks) are silent. The second submission unlocks the recap for both.
     *
     * @return self::RESULT_*
     */
    public function submit(MonthlyCheckin $cycle, User $user, array $answers): string
    {
        [$entry, $first, $revealed] = DB::transaction(function () use ($cycle, $user, $answers) {
            $locked = MonthlyCheckin::whereKey($cycle->id)->lockForUpdate()->firstOrFail();
            $entry = $this->entryFor($locked, $user);
            $first = ! $entry->isSubmitted();

            $entry->fill($answers);
            $entry->submitted_at ??= now();
            $entry->snoozed_until = null;
            $entry->save();

            $theirs = $locked->entries()->where('user_id', '!=', $user->id)->first();
            $revealed = false;

            if (! $locked->isRevealed() && $theirs?->isSubmitted()) {
                $locked->forceFill([
                    'revealed_at' => now(),
                    'stamp_key' => CheckinStamp::choose(
                        (int) $entry->vibe,
                        (int) $theirs->vibe,
                        filled($entry->hard_moment) && filled($theirs->hard_moment),
                    ),
                ])->save();
                $revealed = true;
            }

            return [$entry, $first, $revealed];
        });

        $cycle->refresh();
        $partner = $user->partner();

        if ($first && $partner) {
            $revealed ? $this->notifyRevealed($cycle, $partner) : $this->notifyPartnerDone($cycle, $user, $partner);
        }

        return match (true) {
            $cycle->isRevealed() => self::RESULT_REVEALED,
            $entry->isSubmitted() && $first => self::RESULT_WAITING,
            default => self::RESULT_UPDATED,
        };
    }

    /** "Not now": the reminder comes back in a couple of days. No counter, no nagging. */
    public function snooze(MonthlyCheckin $cycle, User $user, int $days): MonthlyCheckinEntry
    {
        $entry = $this->entryFor($cycle, $user);
        $entry->snoozed_until = now()->addDays($days)->setTime(self::DUE_HOUR, 0);
        $entry->save();

        return $entry;
    }

    /**
     * Sends the "it's time" push, and the "back again" push once a snooze has run out.
     * Each push is claimed with an atomic update first, so overlapping runs never double-send.
     *
     * @return int number of notifications sent
     */
    public function remindDue(): int
    {
        $cycle = $this->current();

        if (! $cycle || $cycle->isRevealed()) {
            return 0;
        }

        $sent = 0;

        foreach (User::all() as $user) {
            $entry = $this->entryFor($cycle, $user);

            if ($entry->isSubmitted()) {
                continue;
            }

            if ($entry->snoozed_until === null) {
                if (now()->lt($cycle->due_at) || ! $this->claim($entry, 'due_notified_at')) {
                    continue;
                }

                $this->push->sendToUser($user, [
                    'title' => 'Havi visszatekintés 🌙',
                    'body' => 'Hogy telt az elmúlt hónap veletek? Pár perc az egész, ráérsz 💗',
                    'url' => '/checkins',
                    'tag' => 'checkin-due-'.$cycle->id,
                ]);
            } elseif ($entry->snoozed_until->lte(now()) && $this->claim($entry, 'remind_notified_at', true)) {
                $this->push->sendToUser($user, [
                    'title' => 'Visszahoztuk a havi visszatekintést 🌿',
                    'body' => 'Ha most jó pillanat, pár perc az egész. Ha nem, nyugodtan halaszthatsz még.',
                    'url' => '/checkins',
                    'tag' => 'checkin-remind-'.$cycle->id,
                ]);
            } else {
                continue;
            }

            $sent++;
        }

        return $sent;
    }

    private function claim(MonthlyCheckinEntry $entry, string $column, bool $afterSnooze = false): bool
    {
        $query = MonthlyCheckinEntry::whereKey($entry->id);

        if ($afterSnooze) {
            // A fresh snooze re-arms the reminder.
            $query->where(fn ($q) => $q->whereNull($column)->orWhereColumn($column, '<', 'snoozed_until'));
        } else {
            $query->whereNull($column);
        }

        return (bool) $query->update([$column => now()]);
    }

    private function notifyPartnerDone(MonthlyCheckin $cycle, User $author, User $partner): void
    {
        $this->push->sendToUser($partner, [
            'title' => "{$author->name} elkészült a havi visszatekintéssel 💗",
            'body' => 'Ha te is kész vagy, együtt nyílik meg a közös emlékkártyátok.',
            'url' => '/checkins',
            'tag' => 'checkin-partner-'.$cycle->id,
        ]);
    }

    private function notifyRevealed(MonthlyCheckin $cycle, User $partner): void
    {
        $this->push->sendToUser($partner, [
            'title' => 'Kinyílt a közös havi emlékkártyátok ✨',
            'body' => "Mindketten kész vagytok: nézzétek meg, milyen volt a(z) {$cycle->label()}.",
            'url' => '/checkins/'.$cycle->id,
            'tag' => 'checkin-revealed-'.$cycle->id,
        ]);
    }
}
