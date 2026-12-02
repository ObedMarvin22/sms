<?php

namespace App\Console\Commands;

use App\Actions\Payroll\SendPayrollDeadlines;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payroll:deadlines')]
#[Description('Remind payroll staff of SSNIT and PAYE to be paid over')]
class PayrollDeadlinesCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, SendPayrollDeadlines $deadlines): int
    {
        $sent = 0;
        School::where('status', '!=', SchoolStatus::Suspended->value)->each(function (School $school) use ($currentSchool, $deadlines, &$sent): void {
            $sent += $currentSchool->runFor($school, fn (): int => $deadlines->handle());
        });
        $this->components->info("Reminded payroll staff of {$sent} SSNIT and PAYE payments.");

        return self::SUCCESS;
    }
}
