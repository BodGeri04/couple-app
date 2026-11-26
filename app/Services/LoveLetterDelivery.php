<?php

namespace App\Services;

use App\Models\LoveLetter;

class LoveLetterDelivery
{
    public function __construct(private PushService $push) {}

    /**
     * Notify the recipients of every letter whose time has come. Each letter is claimed with an
     * atomic update first, so overlapping runs can never send the same notification twice.
     *
     * @return int number of letters delivered
     */
    public function deliverDue(): int
    {
        $delivered = 0;

        LoveLetter::due()->whereNull('delivered_at')->with(['sender:id,name', 'recipient'])->orderBy('scheduled_at')->each(
            function (LoveLetter $letter) use (&$delivered) {
                $claimed = LoveLetter::whereKey($letter->id)->whereNull('delivered_at')->update(['delivered_at' => now()]);

                if (! $claimed || ! $letter->recipient) {
                    return;
                }

                $this->push->sendToUser($letter->recipient, [
                    'title' => "Levelet kaptál {$letter->sender?->name} felől 💌",
                    'body' => 'Koppints a borítékra a kibontásához 💗',
                    'url' => '/dashboard',
                    'tag' => 'love-letter-'.$letter->id,
                ]);

                $delivered++;
            },
        );

        return $delivered;
    }
}
