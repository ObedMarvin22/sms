<?php

namespace App\Actions\Payroll;

use App\Models\PayrollRun;
use App\Models\Payslip;

/**
 * Payroll for payroll staff at a glance (Sprint 15, step 6): what each approved month cost the
 * school, and the latest month by department.
 */
class PayrollFigures
{
    /**
     * The last twelve approved months, oldest first.
     *
     * @return list<array{month: string, label: string, gross: int, employer: int, cost: int, net: int, paye: int, people: int}>
     */
    public function months(): array
    {
        $runs = PayrollRun::whereIn('status', ['approved', 'paid'])->orderByDesc('month')->limit(12)->get()->reverse()->values();
        $rows = [];
        foreach ($runs as $run) {
            $t = RunPayroll::totals($run);
            $rows[] = ['month' => $run->month->toDateString(), 'label' => $run->month->format('M Y'), 'gross' => $t['gross'], 'employer' => $t['ssnit_employer'],
                'cost' => $t['cost'], 'net' => $t['net'], 'paye' => $t['paye'], 'people' => $t['people']];
        }

        return $rows;
    }

    /**
     * The latest approved month's cost by department (from the payslips' snapshots).
     *
     * @return array{month: string|null, rows: list<array{label: string, cost: int, people: int}>}
     */
    public function departments(): array
    {
        $run = PayrollRun::whereIn('status', ['approved', 'paid'])->orderByDesc('month')->first();
        if ($run === null) {
            return ['month' => null, 'rows' => []];
        }
        $rows = Payslip::where('payroll_run_id', $run->id)->get()
            ->groupBy(fn (Payslip $p): string => (string) ($p->snapshot['department'] ?? 'No department'))
            ->map(fn ($g, $name) => ['label' => (string) $name, 'cost' => (int) $g->sum('gross') + (int) $g->sum('ssnit_employer'), 'people' => $g->count()])
            ->sortByDesc('cost')->all();

        return ['month' => $run->name(), 'rows' => array_values($rows)];
    }
}
