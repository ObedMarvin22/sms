<?php

namespace App\Actions\Payroll;

use App\Enums\PayrollStatus;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Correcting an approved payslip (Sprint 15, step 6): an approved month never changes, so a
 * mistake is put right in the next open month: pay still owed (taxed in that month, if it is
 * taxable pay) or an overpayment taken back. The reason and the payslip it corrects are kept,
 * and it is logged. It can be withdrawn while that month is still a draft.
 */
class CorrectPayslip
{
    public function handle(User $by, Payslip $payslip, string $kind, string $label, string $amount, bool $taxable, string $reason): PayrollAdjustment
    {
        PayDetails::authorize($by);
        if (! $payslip->run->status->locked()) {
            throw ValidationException::withMessages(['correction' => 'This month is still a draft: change it directly.']);
        }
        if (! in_array($kind, [PayslipLine::PAY, PayslipLine::DEDUCTION], true)) {
            throw ValidationException::withMessages(['kind' => 'Choose pay still owed or an overpayment to take back.']);
        }
        $label = trim($label);
        $reason = trim($reason);
        if (mb_strlen($label) < 2 || mb_strlen($label) > 60) {
            throw ValidationException::withMessages(['label' => 'Say what it is, e.g. "Responsibility allowance".']);
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 200) {
            throw ValidationException::withMessages(['reason' => 'Say what went wrong, so the payslip explains it.']);
        }
        try {
            $pesewas = Money::parse($amount)->pesewas;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount in cedis.']);
        }
        if ($pesewas <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount more than nothing.']);
        }
        $month = self::nextOpenMonth();
        $adjustment = PayrollAdjustment::create([
            'staff_id' => $payslip->staff_id, 'month' => $month, 'kind' => $kind,
            'label' => "Correction for {$payslip->run->name()}: {$label}", 'amount' => $pesewas,
            'taxable' => $kind === PayslipLine::PAY && $taxable, 'reason' => $reason, 'corrects_payslip_id' => $payslip->id, 'created_by' => $by->id,
        ]);
        activity('payroll')->performedOn($payslip)->causedBy($by)->event('corrected')
            ->withProperties(['adjustment_id' => $adjustment->id, 'kind' => $kind, 'amount' => $pesewas, 'month' => $month->format('Y-m'), 'reason' => $reason])->log('payslip corrected');
        $this->recompute($month);

        return $adjustment;
    }

    public function withdraw(User $by, PayrollAdjustment $adjustment): void
    {
        PayDetails::authorize($by);
        $run = PayrollRun::whereDate('month', $adjustment->month)->first();
        if ($adjustment->corrects_payslip_id === null || ($run !== null && $run->status !== PayrollStatus::Draft)) {
            throw ValidationException::withMessages(['correction' => 'Only a correction for a month not yet submitted can be withdrawn.']);
        }
        activity('payroll')->performedOn($adjustment)->causedBy($by)->event('correction_withdrawn')->withProperties(['label' => $adjustment->label])->log('correction withdrawn');
        $adjustment->delete();
        $this->recompute($adjustment->month);
    }

    /**
     * The month after the last approved one, or this month when none is approved yet.
     */
    public static function nextOpenMonth(): CarbonImmutable
    {
        $locked = PayrollLock::lastLocked();

        return $locked === null ? CarbonImmutable::today()->startOfMonth() : $locked->addMonthNoOverflow()->startOfMonth();
    }

    private function recompute(CarbonImmutable $month): void
    {
        $run = PayrollRun::whereDate('month', $month)->first();
        if ($run !== null && $run->status === PayrollStatus::Draft) {
            app(RunPayroll::class)->compute($run);
        }
    }
}
