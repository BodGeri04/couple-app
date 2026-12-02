<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A private scratchpad line. Always scoped to its author; there is no way for the partner to read it. */
class CheckinNote extends Model
{
    /** Owner and period are set explicitly in the controller. */
    protected $fillable = ['body'];

    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'period' => $this->period,
            'body' => $this->body,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
