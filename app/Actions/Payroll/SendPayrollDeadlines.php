<?php

namespace App\Actions\Payroll;

use App\Enums\PermissionKey;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Notifications\PayrollDeadline;
use App\Support\Money\Money;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;

/**
 * The daily check for SSNIT (by the 14th) and PAYE (by the 15th) of approved months not yet paid
 * over (Sprint 15, step 5). Reminds payroll staff three days before, on the day and the day after;
 * other days nothing goes, so no stamps are needed.
 */
class SendPayrollDeadlines
{
    public const REMIND_ON = [3, 0, -1]; // days before the deadline

    public function __construct(private CurrentSchool $currentSchool) {}

    public function handle(): int
    {
        $today = CarbonImmutable::today();
        $due = [];
        foreach (PayrollRun::whereIn('status', ['approved', 'paid'])->where(fn ($q) => $q->whereNull('ssnit_paid_on')->orWhereNull('paye_paid_on'))->get() as $run) {
            $d = $run->deadlines();
            $totals = Payslip::where('payroll_run_id', $run->id)->selectRaw('SUM(ssnit_employee + ssnit_employer) AS ssnit, SUM(paye) AS paye')->toBase()->first();
            foreach (['ssnit' => 'SSNIT', 'paye' => 'PAYE'] as $key => $label) {
                $days = (int) $today->diffInDays($d[$key], false);
                if ($run->getAttribute("{$key}_paid_on") === null && in_array($days, self::REMIND_ON, true)) {
                    $due[] = "{$label} for {$run->name()} (".Money::pesewas((int) ($totals->{$key} ?? 0))->format().') '.($days < 0 ? 'was due' : 'is due').' by '.$d[$key]->format('D j M');
                }
            }
        }
        if ($due === []) {
            return 0;
        }
        $notice = new PayrollDeadline($this->currentSchool->require(), $due);
        foreach (User::where('school_id', $this->currentSchool->require()->id)->whereNull('deactivated_at')->get() as $user) {
            if ($user->can(PermissionKey::PayrollManage->value)) {
                $user->notify($notice);
            }
        }

        return count($due);
    }
}
