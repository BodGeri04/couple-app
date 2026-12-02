<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonthlyCheckin extends Model
{
    private const MONTHS = [
        1 => 'január', 2 => 'február', 3 => 'március', 4 => 'április', 5 => 'május', 6 => 'június',
        7 => 'július', 8 => 'augusztus', 9 => 'szeptember', 10 => 'október', 11 => 'november', 12 => 'december',
    ];

    /** Everything is set explicitly by MonthlyCheckins. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'revealed_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(MonthlyCheckinEntry::class);
    }

    public function entryFor(User $user): ?MonthlyCheckinEntry
    {
        return $this->entries->firstWhere('user_id', $user->id);
    }

    public function isRevealed(): bool
    {
        return $this->revealed_at !== null;
    }

    /** "2026. november" */
    public function label(): string
    {
        [$year, $month] = array_map('intval', explode('-', $this->period));

        return $year.'. '.self::MONTHS[$month];
    }
}
