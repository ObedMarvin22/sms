<?php

namespace App\Actions\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * What the school does with an approved payroll (Sprint 15, step 5; Obed's choice E): the lists
 * to pay staff by bank, mobile money and cash, the SSNIT Tier 1 and Tier 2 schedules, and the GRA
 * PAYE return, as Excel (or PDF) with every column those need. Figures come from the payslips'
 * own snapshots, so they match the payslips exactly. Payroll staff mark when SSNIT and PAYE were
 * paid over, and the deadline reminders stop.
 */
class PayrollFiles
{
    public const FILES = ['payments' => 'Payment lists', 'ssnit' => 'SSNIT Tier 1 schedule', 'tier2' => 'Tier 2 schedule', 'paye' => 'GRA PAYE return'];

    public function table(PayrollRun $run, string $file): ReportTable
    {
        if (! $run->status->locked()) {
            throw ValidationException::withMessages(['file' => 'Files are ready once the month is approved.']);
        }
        $slips = Payslip::with('lines')->where('payroll_run_id', $run->id)->get()->sortBy(fn (Payslip $p) => $p->snapshot['name'])->values();
        $c = fn (int $p) => number_format($p / 100, 2, '.', '');
        $title = (self::FILES[$file] ?? abort(404)).', '.$run->name();
        $table = new ReportTable($title, [$run->name()]);

        return match ($file) {
            'payments' => $this->payments($table, array_values($slips->all()), $c),
            'ssnit' => $table->section('SSNIT Tier 1', ['Name', 'SSNIT number', 'Ghana Card', 'Basic salary (insurable)', 'Employee 5.5%', 'Employer 13%', 'Total 18.5%', 'To SSNIT (Tier 1)', 'To Tier 2'],
                array_values($slips->filter(fn (Payslip $p) => $p->ssnit_base > 0)->map(fn (Payslip $p) => [
                    $p->snapshot['name'], (string) $p->snapshot['ssnit_number'], (string) $p->snapshot['ghana_card'], $c($p->ssnit_base),
                    $c($p->ssnit_employee), $c($p->ssnit_employer), $c($p->ssnit_employee + $p->ssnit_employer), $c($p->ssnit_tier1), $c($p->ssnit_tier2),
                ])->all()),
                ['Total', '', '', $c((int) $slips->sum('ssnit_base')), $c((int) $slips->sum('ssnit_employee')), $c((int) $slips->sum('ssnit_employer')),
                    $c((int) $slips->sum('ssnit_employee') + (int) $slips->sum('ssnit_employer')), $c((int) $slips->sum('ssnit_tier1')), $c((int) $slips->sum('ssnit_tier2'))],
                [3, 4, 5, 6, 7, 8]),
            'tier2' => $table->section('Tier 2', ['Name', 'SSNIT number', 'Ghana Card', 'Basic salary (insurable)', 'Tier 2 (5%)'],
                array_values($slips->filter(fn (Payslip $p) => $p->ssnit_tier2 > 0)->map(fn (Payslip $p) => [
                    $p->snapshot['name'], (string) $p->snapshot['ssnit_number'], (string) $p->snapshot['ghana_card'], $c($p->ssnit_base), $c($p->ssnit_tier2),
                ])->all()),
                ['Total', '', '', $c((int) $slips->sum('ssnit_base')), $c((int) $slips->sum('ssnit_tier2'))], [3, 4]),
            default => $table->section('PAYE', ['Name', 'TIN (Ghana Card)', 'Basic salary', 'Taxable allowances', 'Allowances not taxed', 'Total taxable', 'SSNIT (employee)', 'Chargeable income', 'PAYE'],
                array_values($slips->map(function (Payslip $p) use ($c): array {
                    $untaxed = (int) $p->lines->where('kind', 'pay')->where('taxable', false)->sum('amount');

                    return [$p->snapshot['name'], (string) $p->snapshot['ghana_card'], $c($p->basic), $c($p->taxable - $p->basic), $c($untaxed),
                        $c($p->taxable), $c($p->ssnit_employee), $c($p->chargeable), $c($p->paye)];
                })->all()),
                ['Total', '', $c((int) $slips->sum('basic')), $c((int) $slips->sum('taxable') - (int) $slips->sum('basic')), '', $c((int) $slips->sum('taxable')),
                    $c((int) $slips->sum('ssnit_employee')), $c((int) $slips->sum('chargeable')), $c((int) $slips->sum('paye'))],
                [2, 3, 4, 5, 6, 7, 8]),
        };
    }

    /**
     * Marks SSNIT or PAYE as paid over to SSNIT or GRA.
     */
    public function markFiled(User $by, PayrollRun $run, string $which, string $on): PayrollRun
    {
        PayDetails::authorize($by);
        if (! in_array($which, ['ssnit', 'paye'], true) || ! $run->status->locked()) {
            throw ValidationException::withMessages(['filed' => 'Only an approved payroll is paid over.']);
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) !== 1 || CarbonImmutable::parse($on)->gt(today()) || CarbonImmutable::parse($on)->lt($run->month)) {
            throw ValidationException::withMessages(['filed' => 'Give the day it was paid, not in the future.']);
        }
        $run->forceFill(["{$which}_paid_on" => $on])->save();
        activity('payroll')->performedOn($run)->causedBy($by)->event("{$which}_paid")->withProperties(['on' => $on])->log(strtoupper($which).' paid over');

        return $run;
    }

    /**
     * @param  list<Payslip>  $slips
     * @param  \Closure(int): string  $c
     */
    private function payments(ReportTable $table, array $slips, \Closure $c): ReportTable
    {
        $by = fn (string $method) => array_values(array_filter($slips, fn (Payslip $p) => ($p->snapshot['pay_method'] ?? null) === $method));
        $bank = $by('bank');
        $momo = $by('momo');
        $other = array_values(array_filter($slips, fn (Payslip $p) => ! in_array($p->snapshot['pay_method'] ?? null, ['bank', 'momo'], true)));

        return $table
            ->section('Bank transfers', ['Name', 'Bank', 'Branch', 'Account number', 'Amount (GH₵)'],
                array_map(fn (Payslip $p) => [$p->snapshot['name'], (string) $p->snapshot['bank_name'], (string) $p->snapshot['bank_branch'], (string) $p->snapshot['bank_account'], $c($p->net)], $bank),
                ['Total', '', '', '', $c(array_sum(array_map(fn (Payslip $p) => $p->net, $bank)))], [4])
            ->section('Mobile money', ['Name', 'Number', 'Amount (GH₵)'],
                array_map(fn (Payslip $p) => [$p->snapshot['name'], (string) $p->snapshot['momo_number'], $c($p->net)], $momo),
                ['Total', '', $c(array_sum(array_map(fn (Payslip $p) => $p->net, $momo)))], [2])
            ->section('Cash or not set', ['Name', 'How', 'Amount (GH₵)'],
                array_map(fn (Payslip $p) => [$p->snapshot['name'], ($p->snapshot['pay_method'] ?? null) === 'cash' ? 'Cash' : 'Not set: add it to their staff file', $c($p->net)], $other),
                ['Total', '', $c(array_sum(array_map(fn (Payslip $p) => $p->net, $other)))], [2]);
    }
}
