<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * "Gondolok rád": a short-lived, cache-only nudge between the two partners.
 * Nothing is written to the database.
 */
class ThinkingOfYou
{
    public const TTL_MINUTES = 15;

    private function inboxKey(int $recipientId): string
    {
        return "thinking-of-you:inbox:{$recipientId}";
    }

    private function cooldownKey(int $senderId): string
    {
        return "thinking-of-you:cooldown:{$senderId}";
    }

    /**
     * Leave the nudge for the partner. Returns false while the sender is still on cooldown.
     */
    public function send(User $from, User $to): bool
    {
        $now = now();

        // add() is atomic, so double taps / parallel requests cannot slip through.
        $allowed = Cache::add(
            $this->cooldownKey($from->id),
            $now->copy()->addMinutes(self::TTL_MINUTES)->timestamp,
            $now->copy()->addMinutes(self::TTL_MINUTES),
        );

        if (! $allowed) {
            return false;
        }

        Cache::put($this->inboxKey($to->id), [
            'from_id' => $from->id,
            'from_name' => $from->name,
            'sent_at' => $now->timestamp,
        ], $now->copy()->addMinutes(self::TTL_MINUTES));

        return true;
    }

    /**
     * Read and clear the nudge waiting for this user, so it is shown exactly once.
     *
     * @return array{from_id: int, from_name: string, sent_at: int}|null
     */
    public function consume(User $user): ?array
    {
        return Cache::pull($this->inboxKey($user->id));
    }

    /** Seconds until the user may send again (0 = may send now). */
    public function cooldownRemaining(User $user): int
    {
        $until = Cache::get($this->cooldownKey($user->id));

        return $until ? max(0, (int) $until - now()->timestamp) : 0;
    }
}
