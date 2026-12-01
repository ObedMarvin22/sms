<?php

namespace App\Actions\Analytics;

use App\Actions\Paystack\ResolvePaystackAttention;
use App\Actions\Reports\BillingSummaryReport;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Models\AdmissionApplication;
use App\Models\Enrolment;
use App\Models\Payment;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\Student;
use App\Models\Term;
use Carbon\CarbonImmutable;

/**
 * The whole-school overview (Sprint 13, step 2): pupils on roll, attendance, fees, admissions and
 * the PTA meeting, for one term. Plain numbers only (no models), so it can be cached. Fee figures
 * come from the finance reports, so they always agree with them.
 */
class SchoolOverview
{
    public const IN_PROGRESS = [ApplicationStatus::Submitted, ApplicationStatus::Invited, ApplicationStatus::Offered, ApplicationStatus::Waitlisted, ApplicationStatus::Accepted];

    public function __construct(private AttendanceFigures $attendance) {}

    /**
     * @return array{
     *     term: array{id: int, name: string, current: bool, starts_on: string, ends_on: string},
     *     pupils: array{now: int, atStart: int, joined: int, left: int},
     *     attendance: array{today: float|null, todayMarked: int, term: float|null, weeks: list<array{start: string, rate: float|null, present: int, total: int}>, missing: int},
     *     admissions: array{open: int, toDecide: int, newThisWeek: int},
     *     pta: array{title: string, when: string, past: bool, booked: int, came: int}|null
     * }
     */
    public function handle(Term $term): array
    {
        $today = CarbonImmutable::today();
        $until = $today->min($term->ends_on)->max($term->starts_on);
        $current = $term->starts_on->lte($today) && $term->ends_on->gte($today);
        $todayFigures = $current ? $this->attendance->totals($today, $today) : ['rate' => null, 'total' => 0];

        return [
            'term' => ['id' => $term->id, 'name' => $term->name, 'current' => $current, 'starts_on' => $term->starts_on->toDateString(), 'ends_on' => $term->ends_on->toDateString()],
            'pupils' => [
                'now' => $this->onRoll($until),
                'atStart' => $this->onRoll($term->starts_on),
                // Joined during the term: admitted after its first day (the first day's pupils were there from the start).
                'joined' => Student::whereDate('admitted_on', '>', $term->starts_on)->whereDate('admitted_on', '<=', $until)->count(),
                'left' => Enrolment::whereBetween('ends_on', [$term->starts_on->toDateString(), $until->toDateString()])
                    ->whereIn('status', [EnrolmentStatus::Withdrawn->value, EnrolmentStatus::TransferredOut->value])->distinct()->count('student_id'),
            ],
            'attendance' => [
                'today' => $todayFigures['rate'],
                'todayMarked' => $todayFigures['total'],
                'term' => $this->attendance->totals($term->starts_on, $until)['rate'],
                'weeks' => $this->attendance->weekly($term),
                'missing' => $current ? $this->attendance->missingToday() : 0,
            ],
            'admissions' => [
                'open' => AdmissionApplication::whereIn('status', array_map(fn ($s) => $s->value, self::IN_PROGRESS))->count(),
                'toDecide' => AdmissionApplication::where('status', ApplicationStatus::Submitted->value)->count(),
                'newThisWeek' => AdmissionApplication::where('created_at', '>=', $today->startOfWeek())->count(),
            ],
            'pta' => $this->pta($term),
        ];
    }

    /**
     * Fees for the term, from the finance reports (only for staff who can see finance).
     *
     * @return array{billed: int, paid: int, rate: float|null, collected: int, owing: int, debtors: int, weeks: list<array{start: string, total: int}>, checks: int}
     */
    public function fees(Term $term): array
    {
        $today = CarbonImmutable::today();
        $until = $today->min($term->ends_on)->max($term->starts_on);
        $billing = app(BillingSummaryReport::class)->handle($term)['totals'];
        $debtors = app(DebtorsReport::class)->handle();

        $daily = Payment::query()->whereNull('reversed_at')->whereBetween('paid_on', [$term->starts_on->toDateString(), $until->toDateString()])
            ->selectRaw('paid_on, SUM(amount) AS total')->groupBy('paid_on')->toBase()->pluck('total', 'paid_on');
        $weeks = [];
        for ($start = $term->starts_on->startOfWeek(); $start->lte($until); $start = $start->addWeek()) {
            $weeks[$start->toDateString()] = ['start' => $start->toDateString(), 'total' => 0];
        }
        foreach ($daily as $day => $total) {
            $key = CarbonImmutable::parse((string) $day)->startOfWeek()->toDateString();
            if (isset($weeks[$key])) {
                $weeks[$key]['total'] += (int) $total;
            }
        }

        return [
            'billed' => $billing['net']->pesewas,
            'paid' => $billing['paid']->pesewas,
            'rate' => $billing['rate'],
            'collected' => app(CollectionsReport::class)->handle($term->starts_on->toDateString(), $until->toDateString())['total']->pesewas,
            'owing' => $debtors['owing']->pesewas,
            'debtors' => $debtors['count'],
            'weeks' => array_values($weeks),
            'checks' => ResolvePaystackAttention::open()->count(),
        ];
    }

    /**
     * Pupils enrolled on a day: started by then and not yet left.
     */
    private function onRoll(CarbonImmutable $day): int
    {
        return Enrolment::whereDate('starts_on', '<=', $day)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))
            ->distinct()->count('student_id');
    }

    /**
     * The term's PTA meeting: the next one coming, else the last one held.
     *
     * @return array{title: string, when: string, past: bool, booked: int, came: int}|null
     */
    private function pta(Term $term): ?array
    {
        $today = CarbonImmutable::today();
        $inTerm = PtaMeeting::whereBetween('meets_on', [$term->starts_on->toDateString(), $term->ends_on->toDateString()]);
        $meeting = (clone $inTerm)->whereDate('meets_on', '>=', $today)->orderBy('meets_on')->first()
            ?? (clone $inTerm)->orderByDesc('meets_on')->first();
        if ($meeting === null) {
            return null;
        }
        $bookings = PtaBooking::where('pta_meeting_id', $meeting->id);

        return [
            'title' => $meeting->title,
            'when' => $meeting->when(),
            'past' => $meeting->meets_on->lt($today),
            'booked' => (clone $bookings)->count(),
            'came' => (clone $bookings)->whereNotNull('attended_at')->count(),
        ];
    }
}
