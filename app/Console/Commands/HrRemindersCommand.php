<?php

namespace App\Console\Commands;

use App\Actions\Hr\SendHrReminders;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('hr:reminders')]
#[Description('Remind HR staff of contracts, probations and documents ending in the next 30 days')]
class HrRemindersCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, SendHrReminders $reminders): int
    {
        $sent = 0;
        School::where('status', '!=', SchoolStatus::Suspended->value)->each(function (School $school) use ($currentSchool, $reminders, &$sent): void {
            $sent += $currentSchool->runFor($school, fn (): int => $reminders->handle());
        });

        $this->components->info("Reminded HR staff of {$sent} staff dates.");

        return self::SUCCESS;
    }
}
