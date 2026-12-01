<?php

namespace App\Actions\Analytics;

use App\Actions\Reports\BillingSummaryReport;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Models\Bill;
use App\Models\LedgerEntry;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Support\Fees\InstalmentSchedule;
use Carbon\CarbonImmutable;

/**
 * Fees for the dashboards (Sprint 13, step 4), built from the finance reports so every total
 * agrees with them: billed and paid from Term billing, money in from Collections, what is owed
 * from Debtors. Ageing and instalment standing are worked out from the same ledger. Plain
 * numbers (pesewas), so they can be cached.
 */
class FeeFigures
{
    /** @var list<array{upTo: int|null, label: string}> oldest bucket last; null: no upper limit */
    public const AGES = [
        ['upTo' => 30, 'label' => '0–30 days'], ['upTo' => 60, 'label' => '31–60 days'],
        ['upTo' => 90, 'label' => '61–90 days'], ['upTo' => null, 'label' => 'Over 90 days'],
    ];

    /**
     * @return array{
     *     billed: int, paid: int, rate: float|null, collected: int, owing: int, overdue: int, earlier: int, debtors: int,
     *     weeks: list<array{start: string, cumulative: int}>,
     *     methods: list<array{label: string, total: int, count: int}>,
     *     classes: list<array{class: string, class_id: int|null, net: int, paid: int, owing: int, rate: float|null}>,
     *     ages: list<array{label: string, total: int}>,
     *     plans: array{on_track: int, behind: int}
     * }
     */
    public function handle(Term $term, ?int $classId = null): array
    {
        $today = CarbonImmutable::today();
        $until = $today->min($term->ends_on)->max($term->starts_on);
        $class = $classId === null ? null : SchoolClass::find($classId);

        $billing = app(BillingSummaryReport::class)->handle($term);
        $classIds = SchoolClass::pluck('id', 'name');
        $classes = array_map(fn (array $r) => [
            'class' => $r['class'], 'class_id' => $classIds[$r['class']] ?? null,
            'net' => $r['net']->pesewas, 'paid' => $r['paid']->pesewas, 'owing' => $r['owing']->pesewas, 'rate' => $r['rate'],
        ], $billing['classes']);
        $totals = $class === null ? ['net' => $billing['totals']['net']->pesewas, 'paid' => $billing['totals']['paid']->pesewas, 'rate' => $billing['totals']['rate']]
            : (collect($classes)->firstWhere('class_id', $class->id) ?? ['net' => 0, 'paid' => 0, 'rate' => null]);

        $collections = app(CollectionsReport::class)->handle($term->starts_on->toDateString(), $until->toDateString(), null, $classId);
        $weeks = [];
        $running = 0;
        $byDay = collect($collections['byDay'])->map(fn ($d) => ['day' => $d['date']->toDateString(), 'total' => $d['total']->pesewas]);
        for ($start = $term->starts_on->startOfWeek(); $start->lte($until); $start = $start->addWeek()) {
            $end = $start->addDays(6)->toDateString();
            $running += (int) $byDay->filter(fn ($d) => $d['day'] >= $start->toDateString() && $d['day'] <= $end)->sum('total');
            $weeks[] = ['start' => $start->toDateString(), 'cumulative' => $running];
        }

        $debtors = app(DebtorsReport::class)->handle(['class_id' => $classId]);
        $owingIds = array_map(fn ($r) => $r['student']->id, $debtors['rows']);

        return [
            'billed' => (int) $totals['net'],
            'paid' => (int) $totals['paid'],
            'rate' => $totals['rate'],
            'collected' => $collections['total']->pesewas,
            'owing' => $debtors['owing']->pesewas,
            'overdue' => $debtors['overdue']->pesewas,
            'earlier' => $debtors['earlier']->pesewas,
            'debtors' => $debtors['count'],
            'weeks' => $weeks,
            'methods' => array_map(fn ($m) => ['label' => $m['method']->label(), 'total' => $m['total']->pesewas, 'count' => $m['count']], $collections['byMethod']),
            'classes' => $class === null ? $classes : array_values(array_filter($classes, fn ($c) => $c['class_id'] === $class->id)),
            'ages' => $this->ages($owingIds, $today),
            'plans' => $this->plans($term, $classId, $today),
        ];
    }

    /**
     * What is owed by how long it has been owed. Payments clear the oldest charges first, so
     * what is left is the newest; the buckets add up to the debtors' total exactly.
     *
     * @param  list<int>  $studentIds  pupils who owe
     * @return list<array{label: string, total: int}>
     */
    public function ages(array $studentIds, CarbonImmutable $today): array
    {
        $buckets = array_fill(0, count(self::AGES), 0);
        if ($studentIds !== []) {
            $entries = LedgerEntry::whereIn('student_id', $studentIds)->orderBy('entry_date')->orderBy('id')
                ->toBase()->get(['student_id', 'amount', 'entry_date'])->groupBy('student_id');
            foreach ($entries as $rows) {
                $credit = -(int) $rows->where('amount', '<', 0)->sum('amount');
                foreach ($rows->where('amount', '>', 0) as $debit) {
                    $cleared = min($credit, (int) $debit->amount);
                    $credit -= $cleared;
                    $left = (int) $debit->amount - $cleared;
                    if ($left <= 0) {
                        continue;
                    }
                    $days = (int) CarbonImmutable::parse((string) $debit->entry_date)->diffInDays($today);
                    foreach (self::AGES as $i => $age) {
                        if ($age['upTo'] === null || $days <= $age['upTo']) {
                            $buckets[$i] += $left;
                            break;
                        }
                    }
                }
            }
        }

        return array_map(fn (array $age, int $i) => ['label' => $age['label'], 'total' => $buckets[$i]], self::AGES, array_keys(self::AGES));
    }

    /**
     * Families on an instalment plan this term (two or more instalments): up to date, or behind
     * on an instalment whose day has passed. The same schedule the due-date reminders use.
     *
     * @return array{on_track: int, behind: int}
     */
    public function plans(Term $term, ?int $classId, CarbonImmutable $today): array
    {
        $bills = Bill::with(['instalments', 'student.currentEnrolment.stream'])->where('term_id', $term->id)->get()
            ->filter(fn (Bill $b) => $b->instalments->count() > 1)
            ->filter(fn (Bill $b) => $classId === null || $b->student->currentEnrolment?->stream->school_class_id === $classId);
        if ($bills->isEmpty()) {
            return ['on_track' => 0, 'behind' => 0];
        }
        $balances = LedgerEntry::whereIn('student_id', $bills->pluck('student_id'))->groupBy('student_id')
            ->selectRaw('student_id, SUM(amount) AS balance')->toBase()->pluck('balance', 'student_id');

        $behind = 0;
        foreach ($bills as $bill) {
            $late = collect(InstalmentSchedule::for($bill, (int) ($balances[$bill->student_id] ?? 0)))
                ->contains(fn (array $row) => $row['instalment']->due_on->lt($today) && $row['unpaid'] > 0);
            $behind += $late ? 1 : 0;
        }

        return ['on_track' => $bills->count() - $behind, 'behind' => $behind];
    }
}
