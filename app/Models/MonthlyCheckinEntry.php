<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonthlyCheckinEntry extends Model
{
    public const VIBES = [
        1 => ['emoji' => '🌧️', 'label' => 'Nehezebb hónap'],
        2 => ['emoji' => '🌦️', 'label' => 'Hullámzós'],
        3 => ['emoji' => '⛅', 'label' => 'Békés hétköznapok'],
        4 => ['emoji' => '🌤️', 'label' => 'Jó volt együtt'],
        5 => ['emoji' => '☀️', 'label' => 'Nagyon jó volt'],
    ];

    /** Ownership and state are set explicitly; the answers are the only mass-assignable fields. */
    protected $fillable = ['vibe', 'highlight', 'hard_moment', 'wish'];

    protected function casts(): array
    {
        return [
            'highlight' => 'encrypted',
            'hard_moment' => 'encrypted',
            'wish' => 'encrypted',
            'submitted_at' => 'datetime',
            'snoozed_until' => 'datetime',
            'due_notified_at' => 'datetime',
            'remind_notified_at' => 'datetime',
            'recap_seen_at' => 'datetime',
        ];
    }

    public function checkin(): BelongsTo
    {
        return $this->belongsTo(MonthlyCheckin::class, 'monthly_checkin_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    public function isSnoozed(): bool
    {
        return ! $this->isSubmitted() && $this->snoozed_until !== null && $this->snoozed_until->isFuture();
    }

    /** The author's own view, including the draft. */
    public function toOwnPayload(): array
    {
        return [
            'vibe' => $this->vibe,
            'highlight' => $this->highlight,
            'hard_moment' => $this->hard_moment,
            'wish' => $this->wish,
            'submitted' => $this->isSubmitted(),
            'snoozed_until' => $this->isSnoozed() ? $this->snoozed_until->toIso8601String() : null,
        ];
    }

    /** What the other partner is allowed to see once the recap is unlocked. */
    public function toRevealedPayload(): array
    {
        return [
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'vibe' => $this->vibe,
            'vibe_emoji' => self::VIBES[$this->vibe]['emoji'] ?? null,
            'vibe_label' => self::VIBES[$this->vibe]['label'] ?? null,
            'highlight' => $this->highlight,
            'hard_moment' => $this->hard_moment,
            'wish' => $this->wish,
        ];
    }
}
