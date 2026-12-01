<?php

namespace App\Actions\Reports;

use App\Enums\BillLineKind;
use App\Models\Bill;
use App\Models\BillLine;
use App\Models\LedgerEntry;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Support\Money\Money;
use App\Support\Reports\ReportTable;

/**
 * A term's billing against what has been paid (Sprint 9 step 3):
 *
 * - per class: students billed, gross fees, discounts and scholarships, net billed, paid and
 *   still owed of that net, and the collection rate;
 * - per fee item: what was billed for it;
 * - per discount or scholarship: what was given.
 *
 * "Still owed" of a term's bill follows the debtors rule: what a student owes now is counted
 * against their newest charges first, so a student's term owing is min(balance, net). Paid is
 * net minus that. All amounts are summed from the bills and the ledger.
 */
class BillingSummaryReport
{
    /**
     * @return array{
     *     term: Term,
     *     classes: list<array{class: string, students: int, gross: Money, reductions: Money, net: Money, paid: Money, owing: Money, rate: float|null}>,
     *     totals: array{students: int, gross: Money, reductions: Money, net: Money, paid: Money, owing: Money, rate: float|null},
     *     items: list<array{name: string, students: int, amount: Money}>,
     *     reductions: list<array{name: string, kind: string, students: int, amount: Money}>
     * }
     */
    public function handle(Term $term): array
    {
        $bills = Bill::where('term_id', $term->id)->get(['id', 'student_id', 'school_class_id', 'gross', 'reductions', 'net']);
        $balances = LedgerEntry::whereIn('student_id', $bills->pluck('student_id')->unique())
            ->groupBy('student_id')->selectRaw('student_id, SUM(amount) AS balance')->pluck('balance', 'student_id');
        $classes = SchoolClass::orderBy('sequence')->get()->keyBy('id');

        $byClass = [];
        foreach ($bills as $bill) {
            $net = $bill->net->pesewas;
            $owing = min(max(0, (int) ($balances[$bill->student_id] ?? 0)), max(0, $net));
            $key = $bill->school_class_id;
            $byClass[$key] ??= ['students' => 0, 'gross' => 0, 'reductions' => 0, 'net' => 0, 'owing' => 0];
            $byClass[$key]['students']++;
            $byClass[$key]['gross'] += $bill->gross->pesewas;
            $byClass[$key]['reductions'] += $bill->reductions->pesewas;
            $byClass[$key]['net'] += $net;
            $byClass[$key]['owing'] += $owing;
        }

        $rows = [];
        $sum = ['students' => 0, 'gross' => 0, 'reductions' => 0, 'net' => 0, 'owing' => 0];
        foreach ($classes as $id => $class) {
            if (! isset($byClass[$id])) {
                continue;
            }
            $rows[] = $this->row($class->name, $byClass[$id]);
            foreach ($sum as $k => $v) {
                $sum[$k] = $v + $byClass[$id][$k];
            }
        }
        $totals = $this->row('', $sum);
        unset($totals['class']);

        $items = [];
        $lines = BillLine::query()->join('bills', 'bills.id', '=', 'bill_lines.bill_id')->where('bills.term_id', $term->id)
            ->selectRaw('bill_lines.kind, bill_lines.description, COUNT(DISTINCT bills.student_id) AS students, SUM(bill_lines.amount) AS total')
            ->groupBy('bill_lines.kind', 'bill_lines.description')->orderBy('bill_lines.description')->toBase()->get();
        $reductions = [];
        foreach ($lines as $line) {
            $entry = ['name' => (string) $line->description, 'students' => (int) $line->students, 'amount' => Money::pesewas(abs((int) $line->total))];
            if ($line->kind === BillLineKind::Fee->value) {
                $items[] = $entry;
            } else {
                $reductions[] = [...$entry, 'kind' => $line->kind === BillLineKind::Scholarship->value ? 'Scholarship' : 'Discount'];
            }
        }

        return ['term' => $term, 'classes' => $rows, 'totals' => $totals, 'items' => $items, 'reductions' => $reductions];
    }

    public function table(Term $term): ReportTable
    {
        $d = $this->handle($term);
        $rate = fn (?float $r) => $r === null ? '' : number_format($r, 1).'%';
        $t = $d['totals'];

        return (new ReportTable('Term billing summary', ["{$term->name}, {$term->academicYear->name}", 'As at '.today()->format('j M Y')]))
            ->section('By class', ['Class', 'Students', 'Gross', 'Discounts', 'Net billed', 'Paid', 'Owing', 'Collected'],
                array_map(fn ($r) => [$r['class'], $r['students'], $r['gross']->plain(), $r['reductions']->plain(), $r['net']->plain(), $r['paid']->plain(), $r['owing']->plain(), $rate($r['rate'])], $d['classes']),
                ['Total', $t['students'], $t['gross']->plain(), $t['reductions']->plain(), $t['net']->plain(), $t['paid']->plain(), $t['owing']->plain(), $rate($t['rate'])],
                [1, 2, 3, 4, 5, 6, 7])
            ->section('By fee item', ['Fee item', 'Students', 'Billed (GH₵)'],
                array_map(fn ($r) => [$r['name'], $r['students'], $r['amount']->plain()], $d['items']),
                ['Total', '', Money::sum(array_column($d['items'], 'amount'))->plain()], [1, 2])
            ->section('Discounts and scholarships', ['Name', 'Kind', 'Students', 'Given (GH₵)'],
                array_map(fn ($r) => [$r['name'], $r['kind'], $r['students'], $r['amount']->plain()], $d['reductions']),
                ['Total', '', '', Money::sum(array_column($d['reductions'], 'amount'))->plain()], [2, 3]);
    }

    /**
     * @param  array{students: int, gross: int, reductions: int, net: int, owing: int}  $v
     * @return array{class: string, students: int, gross: Money, reductions: Money, net: Money, paid: Money, owing: Money, rate: float|null}
     */
    private function row(string $class, array $v): array
    {
        return [
            'class' => $class,
            'students' => $v['students'],
            'gross' => Money::pesewas($v['gross']),
            'reductions' => Money::pesewas(abs($v['reductions'])),
            'net' => Money::pesewas($v['net']),
            'paid' => Money::pesewas($v['net'] - $v['owing']),
            'owing' => Money::pesewas($v['owing']),
            'rate' => $v['net'] > 0 ? round(($v['net'] - $v['owing']) / $v['net'] * 100, 1) : null,
        ];
    }
}
