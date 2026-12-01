<?php

namespace App\Actions\Reports;

use App\Actions\Paystack\ResolvePaystackAttention;
use App\Models\Payment;
use App\Models\Term;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * The finance summary on the dashboard (Sprint 9 step 5), built from the same reports so the
 * numbers agree with them: collected today and this term, what is owed, the term's collection
 * rate, collections per week for the last 8 weeks, the classes owing most, and how many
 * Paystack checks are waiting.
 */
class FinanceDashboard
{
    public const WEEKS = 8;

    /**
     * @return array{
     *     today: Money, term: Money, termName: string|null, owing: Money, debtors: int, rate: float|null,
     *     weeks: list<array{start: CarbonImmutable, total: Money}>,
     *     topClasses: list<array{class: string, owing: Money, students: int}>,
     *     checks: int
     * }
     */
    public function handle(): array
    {
        $today = today()->toImmutable();
        $term = Term::current()->first();
        $collections = app(CollectionsReport::class);

        $todayTotal = $collections->handle($today->toDateString(), $today->toDateString())['total'];
        $termTotal = $term === null ? Money::zero() : $collections->handle($term->starts_on->toDateString(), $today->max($term->starts_on)->toDateString())['total'];

        $debtors = app(DebtorsReport::class)->handle();
        $byClass = [];
        foreach ($debtors['rows'] as $row) {
            $class = $row['student']->currentEnrolment?->stream->schoolClass->name ?? 'Not in a class now';
            $byClass[$class] ??= ['class' => $class, 'owing' => 0, 'students' => 0];
            $byClass[$class]['owing'] += $row['owing']->pesewas;
            $byClass[$class]['students']++;
        }
        usort($byClass, fn ($a, $b) => $b['owing'] <=> $a['owing']);
        $topClasses = array_map(fn ($c) => ['class' => $c['class'], 'owing' => Money::pesewas($c['owing']), 'students' => $c['students']], array_slice($byClass, 0, 5));

        $start = $today->startOfWeek()->subWeeks(self::WEEKS - 1);
        $weekly = Payment::query()->whereNull('reversed_at')->where('paid_on', '>=', $start->toDateString())
            ->selectRaw('paid_on, SUM(amount) AS total')->groupBy('paid_on')->pluck('total', 'paid_on');
        $weeks = [];
        for ($i = 0; $i < self::WEEKS; $i++) {
            $weekStart = $start->addWeeks($i);
            $sum = 0;
            foreach ($weekly as $date => $total) {
                $day = CarbonImmutable::parse((string) $date);
                if ($day->gte($weekStart) && $day->lt($weekStart->addWeek())) {
                    $sum += (int) $total;
                }
            }
            $weeks[] = ['start' => $weekStart, 'total' => Money::pesewas($sum)];
        }

        $rate = $term === null ? null : app(BillingSummaryReport::class)->handle($term)['totals']['rate'];

        return [
            'today' => $todayTotal,
            'term' => $termTotal,
            'termName' => $term?->name,
            'owing' => $debtors['owing'],
            'debtors' => $debtors['count'],
            'rate' => $rate,
            'weeks' => $weeks,
            'topClasses' => $topClasses,
            'checks' => ResolvePaystackAttention::open()->count(),
        ];
    }
}
