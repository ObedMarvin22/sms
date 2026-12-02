<?php

namespace App\Actions\Payroll;

use App\Enums\LeaveStatus;
use App\Enums\PayrollStatus;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\LeaveRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRates;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\Staff;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Payroll\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * A month's payroll (Sprint 15, step 3). Staff who manage payroll start a month (a draft), add
 * one-off lines (a bonus, overtime, a deduction) and submit it; staff who approve payroll approve
 * it (never one they submitted) or send it back. Approved, it is locked for ever: payslips, rates
 * and loan repayments are fixed, and mistakes are corrected in a later month (step 6). Then it is
 * marked paid when the school has paid everyone from its own account.
 *
 * Each payslip: basic and allowances for the days worked (Obed's choice B: calendar days; joiners,
 * leavers and unpaid leave), SSNIT on that basic, PAYE on chargeable income, then deductions and
 * loan repayments. Bonus and overtime are ordinary taxable pay for now (as agreed).
 */
class RunPayroll
{
    public function start(User $by, string $month): PayrollRun
    {
        PayDetails::authorize($by);
        if (preg_match('/^(\d{4})-(\d{2})$/', trim($month), $m) !== 1 || (int) $m[2] < 1 || (int) $m[2] > 12) {
            throw ValidationException::withMessages(['month' => 'Choose a month.']);
        }
        $first = CarbonImmutable::create((int) $m[1], (int) $m[2], 1);
        if ($first->gt(CarbonImmutable::today()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'Payroll for a month starts in that month.']);
        }
        if (PayrollRun::whereDate('month', $first)->exists()) {
            throw ValidationException::withMessages(['month' => "{$first->format('F Y')} is already started."]);
        }
        $earlier = PayrollRun::whereDate('month', '<', $first)->orderByDesc('month')->first();
        if ($earlier !== null && ! $earlier->status->locked()) {
            throw ValidationException::withMessages(['month' => "Approve {$earlier->name()} first."]);
        }
        PayrollLock::assertOpen($first, 'month');
        $rates = PayrollRates::for($first) ?? throw ValidationException::withMessages(['month' => 'There are no tax rates for that month. Ask Orange Tree.']);

        $run = PayrollRun::create(['month' => $first, 'payroll_rates_id' => $rates->id, 'prepared_by' => $by->id]);
        $this->compute($run);
        activity('payroll')->performedOn($run)->causedBy($by)->event('started')->withProperties(['month' => $first->format('Y-m')])->log('payroll started');

        return $run;
    }

    /**
     * Works every payslip of a draft out again from the pay details, leave and one-off lines.
     *
     * @return list<string> people left out, and why ("Ama Mensah: no basic salary")
     */
    public function compute(PayrollRun $run): array
    {
        $this->assertDraft($run);
        $month = $run->month;
        $end = $month->endOfMonth();
        $days = $month->daysInMonth;
        $calc = new PayrollCalculator($run->rates ?? throw new InvalidArgumentException('A payroll needs its rates.'));
        $missing = [];

        DB::transaction(function () use ($run, $month, $end, $days, $calc, &$missing): void {
            $run->payslips()->delete();
            $staff = Staff::where(fn ($q) => $q->whereDate('employed_on', '<=', $end)->orWhereNull('employed_on'))->get()
                ->filter(fn (Staff $s) => $s->status === StaffStatus::Active || ($s->left_on !== null && $s->left_on->gte($month)));
            foreach ($staff->sortBy(fn (Staff $s) => $s->full_name) as $s) {
                $pay = PayDetails::for($s, $month);
                if ($pay['basic'] === 0) {
                    $missing[] = "{$s->full_name}: no basic salary";

                    continue;
                }
                $from = $s->employed_on === null ? $month : $s->employed_on->max($month);
                $to = $s->left_on === null ? $end : $s->left_on->min($end);
                $worked = max(0, (int) $from->diffInDays($to) + 1) - $this->unpaidLeaveDays($s, $month);
                $worked = max(0, min($days, $worked));
                $share = fn (int $amount) => intdiv($amount * $worked * 2 + $days, 2 * $days); // rounded half up
                $lines = [];
                $basic = $share($pay['basic']);
                $lines[] = ['kind' => PayslipLine::PAY, 'label' => $worked === $days ? 'Basic salary' : "Basic salary ({$worked} of {$days} days)", 'amount' => $basic, 'taxable' => true];
                foreach ($pay['allowances'] as $a) {
                    $lines[] = ['kind' => PayslipLine::PAY, 'label' => $a->label, 'amount' => $share($a->amount), 'taxable' => $a->taxable];
                }
                foreach (PayrollAdjustment::where(['staff_id' => $s->id])->whereDate('month', $month)->get() as $adj) {
                    $lines[] = ['kind' => $adj->kind === PayslipLine::PAY ? PayslipLine::PAY : PayslipLine::DEDUCTION, 'label' => $adj->label,
                        'amount' => $adj->amount, 'taxable' => $adj->kind === PayslipLine::PAY && $adj->taxable, 'payroll_adjustment_id' => $adj->id];
                }
                foreach ($pay['deductions'] as $d) {
                    $lines[] = ['kind' => PayslipLine::DEDUCTION, 'label' => $d->label, 'amount' => $d->amount, 'taxable' => false];
                }
                foreach ($pay['loans'] as $l) {
                    $lines[] = ['kind' => PayslipLine::LOAN, 'label' => $l['loan']->label, 'amount' => $l['due'], 'taxable' => false, 'staff_loan_id' => $l['loan']->id];
                }

                $pays = collect($lines)->where('kind', PayslipLine::PAY);
                $taxableExtra = (int) $pays->where('taxable', true)->sum('amount') - $basic;
                $other = (int) $pays->where('taxable', false)->sum('amount');
                $figures = $calc->month($basic, $taxableExtra, $other, $s->kind->paysSsnit());
                $taken = (int) collect($lines)->whereIn('kind', [PayslipLine::DEDUCTION, PayslipLine::LOAN])->sum('amount');

                $payslip = Payslip::create([
                    'payroll_run_id' => $run->id, 'staff_id' => $s->id, 'days_paid' => $worked, 'days_in_month' => $days,
                    'basic' => $basic, 'gross' => $figures['gross'], 'taxable' => $figures['taxable'],
                    'ssnit_base' => $figures['ssnit']['base'], 'ssnit_employee' => $figures['ssnit']['employee'], 'ssnit_employer' => $figures['ssnit']['employer'],
                    'ssnit_tier1' => $figures['ssnit']['tier1'], 'ssnit_tier2' => $figures['ssnit']['tier2'],
                    'chargeable' => $figures['chargeable'], 'paye' => $figures['paye'], 'deductions' => $taken,
                    'net' => $figures['gross'] - $figures['ssnit']['employee'] - $figures['paye'] - $taken,
                    'snapshot' => self::snapshot($s),
                ]);
                foreach ($lines as $line) {
                    PayslipLine::create(['payslip_id' => $payslip->id, ...$line]);
                }
            }
        });

        return $missing;
    }

    /**
     * A one-off line for one person in a draft month (a bonus, overtime, a deduction).
     */
    public function addOneOff(User $by, PayrollRun $run, Staff $staff, string $kind, string $label, string $amount, bool $taxable): PayrollAdjustment
    {
        PayDetails::authorize($by);
        $this->assertDraft($run);
        if (! in_array($kind, [PayslipLine::PAY, PayslipLine::DEDUCTION], true)) {
            throw ValidationException::withMessages(['kind' => 'Choose pay or a deduction.']);
        }
        $label = trim($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > 80) {
            throw ValidationException::withMessages(['label' => 'Give it a name, e.g. "Overtime: extra classes".']);
        }
        try {
            $pesewas = Money::parse($amount)->pesewas;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount in cedis.']);
        }
        if ($pesewas <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount more than nothing.']);
        }
        $adj = PayrollAdjustment::create(['staff_id' => $staff->id, 'month' => $run->month, 'kind' => $kind, 'label' => $label,
            'amount' => $pesewas, 'taxable' => $kind === PayslipLine::PAY && $taxable, 'created_by' => $by->id]);
        $this->compute($run);

        return $adj;
    }

    public function removeOneOff(User $by, PayrollRun $run, PayrollAdjustment $adjustment): void
    {
        PayDetails::authorize($by);
        $this->assertDraft($run);
        if ($adjustment->corrects_payslip_id !== null) {
            throw ValidationException::withMessages(['adjustment' => 'A correction is removed from Corrections.']);
        }
        $adjustment->delete();
        $this->compute($run);
    }

    public function submit(User $by, PayrollRun $run): PayrollRun
    {
        PayDetails::authorize($by);
        $this->compute($run);
        $run->load('payslips.staff');
        if ($run->payslips->isEmpty()) {
            throw ValidationException::withMessages(['run' => 'There is no one to pay. Set basic salaries in Pay details first.']);
        }
        $short = $run->payslips->first(fn (Payslip $p) => $p->net < 0);
        if ($short !== null) {
            throw ValidationException::withMessages(['run' => "{$short->staff->full_name} would take home less than nothing. Lower a deduction or a loan repayment."]);
        }
        $run->forceFill(['status' => PayrollStatus::Submitted, 'submitted_by' => $by->id, 'submitted_at' => now()])->save();
        activity('payroll')->performedOn($run)->causedBy($by)->event('submitted')->withProperties(self::totals($run))->log('payroll submitted');

        return $run;
    }

    public function approve(User $by, PayrollRun $run): PayrollRun
    {
        $this->assertApprover($by, $run);
        DB::transaction(function () use ($by, $run): void {
            PayrollLock::hold();
            $fresh = PayrollRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== PayrollStatus::Submitted) {
                throw ValidationException::withMessages(['run' => 'Only a payroll waiting for approval can be approved.']);
            }
            $run->forceFill(['status' => PayrollStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()])->save();
            activity('payroll')->performedOn($run)->causedBy($by)->event('approved')->withProperties(self::totals($run))->log('payroll approved');
        });

        return $run;
    }

    public function sendBack(User $by, PayrollRun $run, string $reason): PayrollRun
    {
        $this->assertApprover($by, $run);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => 'Say what needs changing.']);
        }
        if ($run->status !== PayrollStatus::Submitted) {
            throw ValidationException::withMessages(['run' => 'Only a payroll waiting for approval can be sent back.']);
        }
        $run->forceFill(['status' => PayrollStatus::Draft, 'submitted_by' => null, 'submitted_at' => null])->save();
        activity('payroll')->performedOn($run)->causedBy($by)->event('sent_back')->withProperties(['reason' => $reason])->log('payroll sent back');

        return $run;
    }

    public function markPaid(User $by, PayrollRun $run, string $paidOn): PayrollRun
    {
        PayDetails::authorize($by);
        if ($run->status !== PayrollStatus::Approved) {
            throw ValidationException::withMessages(['run' => 'Only an approved payroll can be marked paid.']);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $paidOn) !== 1 || CarbonImmutable::parse($paidOn)->gt(today()) || CarbonImmutable::parse($paidOn)->lt($run->month)) {
            throw ValidationException::withMessages(['paid_on' => 'Give the day the school paid, in or after the month and not in the future.']);
        }
        $run->forceFill(['status' => PayrollStatus::Paid, 'paid_on' => $paidOn, 'paid_by' => $by->id])->save();
        activity('payroll')->performedOn($run)->causedBy($by)->event('paid')->withProperties(['paid_on' => $paidOn])->log('payroll marked paid');

        return $run;
    }

    public function discard(User $by, PayrollRun $run): void
    {
        PayDetails::authorize($by);
        $this->assertDraft($run);
        activity('payroll')->performedOn($run)->causedBy($by)->event('discarded')->withProperties(['month' => $run->month->format('Y-m')])->log('draft payroll discarded');
        $run->delete();
    }

    /**
     * @return array{people: int, gross: int, ssnit_employee: int, ssnit_employer: int, paye: int, deductions: int, net: int, cost: int}
     */
    public static function totals(PayrollRun $run): array
    {
        $p = Payslip::where('payroll_run_id', $run->id)->get();

        return [
            'people' => $p->count(), 'gross' => (int) $p->sum('gross'), 'ssnit_employee' => (int) $p->sum('ssnit_employee'),
            'ssnit_employer' => (int) $p->sum('ssnit_employer'), 'paye' => (int) $p->sum('paye'), 'deductions' => (int) $p->sum('deductions'),
            'net' => (int) $p->sum('net'), 'cost' => (int) $p->sum('gross') + (int) $p->sum('ssnit_employer'),
        ];
    }

    /**
     * The person's details as they are now, kept on the payslip for ever.
     *
     * @return array<string, string|null>
     */
    public static function snapshot(Staff $s): array
    {
        return [
            'name' => $s->full_name, 'staff_number' => $s->staff_number, 'job_title' => $s->job_title, 'department' => $s->department,
            'kind' => $s->kind->label(), 'ssnit_number' => $s->ssnit_number, 'ghana_card' => $s->ghana_card,
            'pay_method' => $s->pay_method?->value, 'bank_name' => $s->bank_name, 'bank_branch' => $s->bank_branch,
            'bank_account' => $s->bank_account, 'momo_number' => $s->momo_number,
        ];
    }

    /**
     * Calendar days of approved unpaid leave in the month (Obed's choice B).
     */
    private function unpaidLeaveDays(Staff $staff, CarbonImmutable $month): int
    {
        $days = 0;
        foreach (LeaveRequest::with('type')->where(['staff_id' => $staff->id, 'status' => LeaveStatus::Approved->value])
            ->whereDate('starts_on', '<=', $month->endOfMonth())->whereDate('ends_on', '>=', $month)->get() as $r) {
            if (! $r->type->paid) {
                $days += (int) $r->starts_on->max($month)->diffInDays($r->ends_on->min($month->endOfMonth())) + 1;
            }
        }

        return $days;
    }

    private function assertDraft(PayrollRun $run): void
    {
        if ($run->status !== PayrollStatus::Draft) {
            throw ValidationException::withMessages(['run' => "{$run->name()} is ".mb_strtolower($run->status->label()).' and cannot change.']);
        }
    }

    private function assertApprover(User $by, PayrollRun $run): void
    {
        if (! $by->can(PermissionKey::PayrollApprove->value)) {
            throw new AuthorizationException('Only staff who approve payroll can do this.');
        }
        if ($run->submitted_by === $by->id) {
            throw new AuthorizationException('Someone else must approve a payroll you submitted.');
        }
    }
}
