<?php

namespace App\Http\Controllers;

use App\Models\CheckinNote;
use App\Models\MonthlyCheckin;
use App\Models\MonthlyCheckinEntry;
use App\Services\CheckinStamp;
use App\Services\MonthlyCheckins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CheckinController extends Controller
{
    public function __construct(private MonthlyCheckins $checkins) {}

    public function index(Request $request): Response
    {
        $me = $request->user();
        $cycle = $this->checkins->current();
        $state = $this->checkins->stateFor($cycle, $me);

        $mine = null;
        $partnerSubmitted = false;

        if ($cycle && ! $cycle->isRevealed()) {
            $mine = $this->checkins->entryFor($cycle, $me)->toOwnPayload();
            // Only the fact that the partner is done is shared, never what they wrote.
            $partnerSubmitted = $cycle->entries()->where('user_id', '!=', $me->id)->whereNotNull('submitted_at')->exists();
        }

        // Jotted-down moments: the month being reflected on, plus anything noted since.
        $notes = CheckinNote::where('user_id', $me->id)
            ->where('period', '>=', $cycle?->period ?? $this->checkins->notePeriod())
            ->latest('id')
            ->get();

        return Inertia::render('Checkins/Index', [
            'cycle' => $cycle ? [
                'id' => $cycle->id,
                'period' => $cycle->period,
                'label' => $cycle->label(),
                'state' => $state,
                'recap_seen' => $this->checkins->recapSeen($cycle, $me),
                'stamp' => $cycle->isRevealed() ? CheckinStamp::payload($cycle->stamp_key) : null,
            ] : null,
            'mine' => $mine,
            'partnerSubmitted' => $partnerSubmitted,
            'notes' => $notes->map->toPayload()->values(),
            'notePeriod' => $this->checkins->notePeriod(),
            'vibes' => collect(MonthlyCheckinEntry::VIBES)->map(fn ($v, $value) => ['value' => $value, ...$v])->values(),
            'snoozeDays' => MonthlyCheckins::SNOOZE_DAYS,
            'archive' => MonthlyCheckin::whereNotNull('revealed_at')
                ->orderByDesc('period')
                ->get()
                ->map(fn (MonthlyCheckin $past) => [
                    'id' => $past->id,
                    'label' => $past->label(),
                    'stamp' => CheckinStamp::payload($past->stamp_key),
                ])->values(),
        ]);
    }

    /** The keepsake card for one month. Only exists once both partners have answered. */
    public function show(Request $request, MonthlyCheckin $checkin): Response|RedirectResponse
    {
        if (! $checkin->isRevealed()) {
            return redirect()->route('checkins.index');
        }

        $me = $request->user()->id;
        $this->checkins->markRecapSeen($checkin, $request->user());

        $entries = $checkin->entries()->with('user:id,name')->whereNotNull('submitted_at')->get()
            ->sortBy(fn ($entry) => $entry->user_id === $me ? 0 : 1)
            ->map->toRevealedPayload()
            ->values();

        return Inertia::render('Checkins/Show', [
            'cycle' => [
                'id' => $checkin->id,
                'label' => $checkin->label(),
                'stamp' => CheckinStamp::payload($checkin->stamp_key),
            ],
            'entries' => $entries,
            'me' => $me,
        ]);
    }

    /** Autosave of the unfinished form. */
    public function draft(Request $request, MonthlyCheckin $checkin): JsonResponse
    {
        abort_if($checkin->isRevealed(), 409);

        $entry = $this->checkins->entryFor($checkin, $request->user());
        abort_if($entry->isSubmitted(), 409);

        $this->checkins->saveDraft($checkin, $request->user(), $this->answers($request, requireVibe: false));

        return response()->json(['saved' => true])->header('Cache-Control', 'no-store');
    }

    public function submit(Request $request, MonthlyCheckin $checkin): RedirectResponse
    {
        abort_if($checkin->isRevealed(), 409);

        $result = $this->checkins->submit($checkin, $request->user(), $this->answers($request, requireVibe: true));

        $message = match ($result) {
            MonthlyCheckins::RESULT_REVEALED => 'Kinyílt a közös emlékkártyátok! ✨',
            MonthlyCheckins::RESULT_WAITING => 'Köszi! A kártya akkor nyílik meg, ha a párod is kész. 💗',
            default => 'A válaszaid frissítve.',
        };

        $response = $result === MonthlyCheckins::RESULT_REVEALED
            ? redirect()->route('checkins.show', $checkin)
            : redirect()->route('checkins.index');

        return $response->with('flash', ['type' => 'success', 'message' => $message]);
    }

    /** "Not now": the reminder returns in a couple of days. */
    public function snooze(Request $request, MonthlyCheckin $checkin): RedirectResponse
    {
        abort_if($checkin->isRevealed(), 409);

        $days = (int) $request->validate([
            'days' => ['required', 'integer', 'in:'.implode(',', MonthlyCheckins::SNOOZE_DAYS)],
        ])['days'];

        $entry = $this->checkins->entryFor($checkin, $request->user());
        abort_if($entry->isSubmitted(), 409);

        $this->checkins->snooze($checkin, $request->user(), $days);

        return back()->with('flash', ['type' => 'success', 'message' => "Rendben, {$days} nap múlva újra szólunk. 🌿"]);
    }

    public function storeNote(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:500'],
        ], [], ['body' => 'jegyzet']);

        $note = new CheckinNote($data);
        $note->user_id = $request->user()->id;
        $note->period = $this->checkins->notePeriod();
        $note->save();

        return back();
    }

    public function destroyNote(Request $request, CheckinNote $note): RedirectResponse
    {
        abort_unless($note->user_id === $request->user()->id, 404);

        $note->delete();

        return back();
    }

    /** Every answer is optional except the vibe, which the stamp is built from. */
    private function answers(Request $request, bool $requireVibe): array
    {
        return $request->validate([
            'vibe' => [$requireVibe ? 'required' : 'nullable', 'integer', 'between:1,5'],
            'highlight' => ['nullable', 'string', 'max:800'],
            'hard_moment' => ['nullable', 'string', 'max:800'],
            'wish' => ['nullable', 'string', 'max:400'],
        ], [], [
            'vibe' => 'hangulat',
            'highlight' => 'legszebb pillanat',
            'hard_moment' => 'nehezebb pillanat',
            'wish' => 'kívánság',
        ]);
    }
}
