<?php

namespace App\Console\Commands;

use App\Services\LoveLetterDelivery;
use Illuminate\Console\Command;

class DeliverLoveLetters extends Command
{
    protected $signature = 'letters:deliver';

    protected $description = 'Send the push notification for every love letter whose scheduled time has arrived';

    public function handle(LoveLetterDelivery $delivery): int
    {
        $count = $delivery->deliverDue();

        $this->info("{$count} letter(s) delivered.");

        return self::SUCCESS;
    }
}
