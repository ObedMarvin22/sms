<?php

namespace App\Actions\Payroll;

use App\Enums\PermissionKey;
use App\Models\PayItem;
use App\Models\PayrollRates;
use App\Models\Staff;
use App\Models\StaffLoan;
use App\Models\User;
use App\Support\Money\Money;
use App\Support\Payroll\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Pay details (Sprint 15, step 2): each person's basic salary, allowances, deductions and loans,
 * set by staff who manage payroll, from a month on. A raise ends the old basic salary and starts
 * the new one, so what someone was paid in any month stays on record. Every change is logged.
 * Months already approved cannot be changed (PayrollLock).
 */
class PayDetails
{
    public const LABEL_MAX = 60;

    public function setBasic(User $by, Staff $staff, string $amount, string $fromMonth): PayItem
    {
        self::authorize($by);
        $pesewas = $this->amount($amount, 'amount');
        $from = $this->month($fromMonth, 'starts_on');

        return DB::transaction(function () use ($by, $staff, $pesewas, $from): PayItem {
            $later = PayItem::where(['staff_id' => $staff->id, 'kind' => PayItem::BASIC])->whereDate('starts_on', '>=', $from)->exists();
            if ($later) {
                throw ValidationException::withMessages(['starts_on' => 'There is already a basic salary from that month or later. End it first.']);
            }
            $current = PayItem::where(['staff_id' => $staff->id, 'kind' => PayItem::BASIC])->whereNull('ends_on')->first();
            $current?->forceFill(['ends_on' => $from->subDay()])->save();

            return PayItem::create(['staff_id' => $staff->id, 'kind' => PayItem::BASIC, 'label' => 'Basic salary', 'amount' => $pesewas,
                'taxable' => true, 'starts_on' => $from, 'created_by' => $by->id]);
        });
    }

    public function addItem(User $by, Staff $staff, string $kind, string $label, string $amount, bool $taxable, string $fromMonth, string $toMonth = ''): PayItem
    {
        self::authorize($by);
        if (! in_array($kind, [PayItem::ALLOWANCE, PayItem::DEDUCTION], true)) {
            throw ValidationException::withMessages(['kind' => 'Choose an allowance or a deduction.']);
        }
        $label = trim($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > self::LABEL_MAX) {
            throw ValidationException::withMessages(['label' => 'Give it a name, e.g. "Transport allowance".']);
        }
        $from = $this->month($fromMonth, 'starts_on');
        $to = trim($toMonth) === '' ? null : $this->month($toMonth, 'ends_on')->endOfMonth();
        if ($to !== null && $to->lt($from)) {
            throw ValidationException::withMessages(['ends_on' => 'The last month must be on or after the first.']);
        }

        return PayItem::create(['staff_id' => $staff->id, 'kind' => $kind, 'label' => $label, 'amount' => $this->amount($amount, 'amount'),
            'taxable' => $kind === PayItem::ALLOWANCE ? $taxable : false, 'starts_on' => $from, 'ends_on' => $to, 'created_by' => $by->id]);
    }

    /**
     * Ends an allowance or deduction after a month (its last month).
     */
    public function endItem(User $by, PayItem $item, string $lastMonth): PayItem
    {
        self::authorize($by);
        $last = $this->month($lastMonth, 'ends_on', allowPast: true)->endOfMonth();
        if ($last->lt($item->starts_on)) {
            throw ValidationException::withMessages(['ends_on' => 'It cannot end before it starts. Remove it instead.']);
        }
        PayrollLock::assertOpen($last->addDay(), 'ends_on'); // the months after it must still be open
        $item->forceFill(['ends_on' => $last])->save();

        return $item;
    }

    public function addLoan(User $by, Staff $staff, string $label, string $principal, string $monthly, string $fromMonth): StaffLoan
    {
        self::authorize($by);
        $label = trim($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > self::LABEL_MAX) {
            throw ValidationException::withMessages(['loan_label' => 'Give it a name, e.g. "Salary advance".']);
        }
        $total = $this->amount($principal, 'principal');
        $each = $this->amount($monthly, 'monthly');
        if ($each > $total) {
            throw ValidationException::withMessages(['monthly' => 'The monthly repayment cannot be more than the loan.']);
        }

        return StaffLoan::create(['staff_id' => $staff->id, 'label' => $label, 'principal' => $total, 'monthly' => $each,
            'starts_on' => $this->month($fromMonth, 'loan_starts_on'), 'created_by' => $by->id]);
    }

    public function stopLoan(User $by, StaffLoan $loan): StaffLoan
    {
        self::authorize($by);
        $loan->forceFill(['stopped_at' => now()])->save();
        activity('payroll')->performedOn($loan)->causedBy($by)->event('loan_stopped')
            ->withProperties(['staff_id' => $loan->staff_id, 'repaid' => PayrollLedger::repaid($loan)])->log('loan stopped');

        return $loan;
    }

    /**
     * What a person is paid in a month, before any one-off lines: basic, allowances, deductions
     * and loan repayments due, with an estimate of SSNIT, PAYE and take-home.
     *
     * @return array{basic: int, allowances: list<PayItem>, deductions: list<PayItem>, loans: list<array{loan: StaffLoan, repaid: int, due: int}>, estimate: array{gross: int, ssnit: int, paye: int, deductions: int, net: int}|null}
     */
    public static function for(Staff $staff, CarbonImmutable $month): array
    {
        $items = PayItem::where('staff_id', $staff->id)->in($month)->orderBy('kind')->orderBy('label')->get();
        $basic = (int) $items->where('kind', PayItem::BASIC)->sum('amount');
        $allowances = array_values($items->where('kind', PayItem::ALLOWANCE)->all());
        $deductions = array_values($items->where('kind', PayItem::DEDUCTION)->all());
        $loans = [];
        foreach (StaffLoan::where('staff_id', $staff->id)->whereNull('stopped_at')->whereDate('starts_on', '<=', $month->endOfMonth())->get() as $loan) {
            $repaid = PayrollLedger::repaid($loan, before: $month);
            $due = min($loan->monthly, max(0, $loan->principal - $repaid));
            if ($due > 0) {
                $loans[] = ['loan' => $loan, 'repaid' => $repaid, 'due' => $due];
            }
        }

        $rates = PayrollRates::for($month);
        $estimate = null;
        if ($rates !== null && $basic > 0) {
            $taxableAllowances = (int) collect($allowances)->where('taxable', true)->sum('amount');
            $other = (int) collect($allowances)->where('taxable', false)->sum('amount');
            $pay = (new PayrollCalculator($rates))->month($basic, $taxableAllowances, $other, $staff->kind->paysSsnit());
            $taken = (int) collect($deductions)->sum('amount') + (int) array_sum(array_column($loans, 'due'));
            $estimate = ['gross' => $pay['gross'], 'ssnit' => $pay['ssnit']['employee'], 'paye' => $pay['paye'], 'deductions' => $taken,
                'net' => $pay['gross'] - $pay['ssnit']['employee'] - $pay['paye'] - $taken];
        }

        return ['basic' => $basic, 'allowances' => $allowances, 'deductions' => $deductions, 'loans' => $loans, 'estimate' => $estimate];
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::PayrollManage->value)) {
            throw new AuthorizationException('Only staff who manage payroll can change pay.');
        }
    }

    /**
     * Who sees someone's pay: payroll staff, and the person themself.
     */
    public static function canSee(User $user, Staff $staff): bool
    {
        return ($staff->user_id !== null && $staff->user_id === $user->id)
            || $user->can(PermissionKey::PayrollManage->value) || $user->can(PermissionKey::PayrollApprove->value);
    }

    private function amount(string $value, string $field): int
    {
        try {
            $pesewas = Money::parse($value)->pesewas;
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'Enter an amount in cedis, like 2,500.']);
        }
        if ($pesewas <= 0) {
            throw ValidationException::withMessages([$field => 'Enter an amount more than nothing.']);
        }

        return $pesewas;
    }

    /**
     * "2026-11" (or "2026-11-01") to the first of that month, refusing months already approved.
     */
    private function month(string $value, string $field, bool $allowPast = false): CarbonImmutable
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{2})(-\d{2})?$/', $value, $m) !== 1 || (int) $m[2] < 1 || (int) $m[2] > 12) {
            throw ValidationException::withMessages([$field => 'Choose a month.']);
        }
        $month = CarbonImmutable::create((int) $m[1], (int) $m[2], 1);
        if (! $allowPast) {
            PayrollLock::assertOpen($month, $field);
        }

        return $month;
    }
}
