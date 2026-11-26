<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoveLetterPhoto extends Model
{
    /** Everything is set explicitly in the controller. */
    protected $fillable = [];

    public function letter(): BelongsTo
    {
        return $this->belongsTo(LoveLetter::class, 'love_letter_id');
    }
}
