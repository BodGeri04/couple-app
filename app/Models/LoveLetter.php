<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoveLetter extends Model
{
    /** Sender and recipient are set explicitly in the controller. */
    protected $fillable = ['title', 'body', 'scheduled_at'];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'delivered_at' => 'datetime',
            'opened_at' => 'datetime',
        ];
    }

    /** Letters whose scheduled time has arrived. A recipient must never see anything else. */
    public function scopeDue(Builder $query): Builder
    {
        return $query->where('scheduled_at', '<=', now());
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(LoveLetterPhoto::class)->orderBy('position')->orderBy('id');
    }

    public function isDue(): bool
    {
        return $this->scheduled_at->lte(now());
    }

    /** The oldest letter that arrived for this user and has not been opened yet. */
    public static function pendingFor(User $user): ?self
    {
        return static::due()
            ->where('recipient_id', $user->id)
            ->whereNull('opened_at')
            ->with('sender:id,name')
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->first();
    }

    /** Just enough to show the envelope; the text and photos are only handed over when it is opened. */
    public function toEnvelope(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'from' => $this->sender?->name,
        ];
    }

    /** The full letter, as the recipient sees it. */
    public function toPayload(): array
    {
        return [
            ...$this->toEnvelope(),
            'body' => $this->body,
            'scheduled_at' => $this->scheduled_at->toIso8601String(),
            'photos' => $this->photos->map(fn (LoveLetterPhoto $photo) => [
                'id' => $photo->id,
                'url' => route('letters.photo', ['letter' => $this->id, 'photo' => $photo->id], false),
            ])->values(),
        ];
    }
}
