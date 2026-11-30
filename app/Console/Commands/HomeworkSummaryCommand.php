<?php

namespace App\Console\Commands;

use App\Actions\Homework\SendHomeworkDigest;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('homework:summary')]
#[Description("Send each family a push with today's new homework")]
class HomeworkSummaryCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, SendHomeworkDigest $digest): int
    {
        $sent = 0;
        School::where('status', '!=', SchoolStatus::Suspended->value)->each(function (School $school) use ($currentSchool, $digest, &$sent): void {
            $sent += $currentSchool->runFor($school, fn (): int => $digest->handle());
        });

        $this->components->info("Sent today's homework to {$sent} families.");

        return self::SUCCESS;
    }
}
