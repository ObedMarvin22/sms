<?php

namespace App\Console\Commands;

use App\Actions\Fees\SendDueReminders;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('fees:due-reminders')]
#[Description('Remind families of fee instalments due in the next days or just missed')]
class FeesDueRemindersCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, SendDueReminders $reminders): int
    {
        $sent = 0;
        School::where('status', '!=', SchoolStatus::Suspended->value)->each(function (School $school) use ($currentSchool, $reminders, &$sent): void {
            $sent += $currentSchool->runFor($school, fn (): int => $reminders->handle());
        });

        $this->components->info("Reminded {$sent} families of fees due.");

        return self::SUCCESS;
    }
}
