<?php

namespace App\Actions\Payroll;

use App\Models\PayslipLine;
use App\Models\StaffLoan;
use Carbon\CarbonImmutable;

/**
 * What approved payslips have taken (Sprint 15): loan repayments so far.
 */
final class PayrollLedger
{
    /**
     * Repaid on a loan by approved or paid payslips (before a month, when given).
     */
    public static function repaid(StaffLoan $loan, ?CarbonImmutable $before = null): int
    {
        return (int) PayslipLine::query()->join('payslips', 'payslips.id', '=', 'payslip_lines.payslip_id')
            ->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->where('payslip_lines.staff_loan_id', $loan->id)
            ->whereIn('payroll_runs.status', ['approved', 'paid'])
            ->when($before !== null, fn ($q) => $q->whereDate('payroll_runs.month', '<', $before?->startOfMonth()))
            ->sum('payslip_lines.amount');
    }
}
