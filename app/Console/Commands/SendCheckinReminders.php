<?php

namespace App\Console\Commands;

use App\Services\MonthlyCheckins;
use App\Services\Settings;
use Illuminate\Console\Command;

class SendCheckinReminders extends Command
{
    protected $signature = 'checkins:remind';

    protected $description = 'Open the monthly check-in and push the "it is time" / "snooze is over" reminders';

    public function handle(MonthlyCheckins $checkins): int
    {
        if (! Settings::bool('feature_checkins')) {
            return self::SUCCESS;
        }

        $count = $checkins->remindDue();

        $this->info("{$count} reminder(s) sent.");

        return self::SUCCESS;
    }
}
