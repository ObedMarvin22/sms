<?php

namespace App\Console\Commands;

use App\Actions\Admissions\CleanUpApplications;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('admissions:clean-up')]
#[Description('Remove the documents of applications declined or withdrawn over 12 months ago')]
class AdmissionsCleanUpCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, CleanUpApplications $cleanUp): int
    {
        $removed = 0;
        School::query()->each(function (School $school) use ($currentSchool, $cleanUp, &$removed): void {
            $removed += $currentSchool->runFor($school, fn (): int => $cleanUp->handle());
        });

        $this->components->info("Removed {$removed} old application documents.");

        return self::SUCCESS;
    }
}
