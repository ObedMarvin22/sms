<?php

namespace App\Actions\Analytics;

use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\Gender;
use App\Models\AdmissionApplication;
use App\Models\Enrolment;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\SchoolClass;
use App\Models\Term;
use Carbon\CarbonImmutable;

/**
 * Pupils, applications and PTA meetings for the dashboards (Sprint 13, step 6). Plain numbers,
 * so they can be cached.
 */
class PeopleFigures
{
    /** The order applications move in; declined and withdrawn end it early. */
    public const PIPELINE = [
        ApplicationStatus::Submitted, ApplicationStatus::Invited, ApplicationStatus::Offered, ApplicationStatus::Waitlisted,
        ApplicationStatus::Accepted, ApplicationStatus::Admitted, ApplicationStatus::Declined, ApplicationStatus::Withdrawn,
    ];

    /**
     * @return array{
     *     classes: list<array{label: string, class_id: int, girls: int, boys: int, unknown: int, joined: int, left: int}>,
     *     totals: array{girls: int, boys: int, unknown: int, joined: int, left: int},
     *     applications: list<array{label: string, status: string, count: int}>,
     *     received: int, admitted: int,
     *     meetings: list<array{title: string, when: string, past: bool, booked: int, walk_ins: int, came: int, turnout: float|null}>
     * }
     */
    public function handle(Term $term): array
    {
        $today = CarbonImmutable::today();
        $until = $today->min($term->ends_on)->max($term->starts_on);

        $onRoll = Enrolment::query()->join('streams', 'streams.id', '=', 'enrolments.stream_id')->join('students', 'students.id', '=', 'enrolments.student_id')
            ->whereDate('enrolments.starts_on', '<=', $until)
            ->where(fn ($q) => $q->whereNull('enrolments.ends_on')->orWhereDate('enrolments.ends_on', '>=', $until))
            ->selectRaw('streams.school_class_id AS class_id, students.gender, COUNT(DISTINCT enrolments.student_id) AS n')
            ->groupBy('streams.school_class_id', 'students.gender')->toBase()->get();
        $joined = Enrolment::query()->join('streams', 'streams.id', '=', 'enrolments.stream_id')->join('students', 'students.id', '=', 'enrolments.student_id')
            ->whereDate('students.admitted_on', '>', $term->starts_on)->whereDate('students.admitted_on', '<=', $until)
            ->whereColumn('enrolments.starts_on', 'students.admitted_on')
            ->selectRaw('streams.school_class_id AS class_id, COUNT(DISTINCT enrolments.student_id) AS n')->groupBy('streams.school_class_id')->toBase()->pluck('n', 'class_id');
        $left = Enrolment::query()->join('streams', 'streams.id', '=', 'enrolments.stream_id')
            ->whereBetween('enrolments.ends_on', [$term->starts_on->toDateString(), $until->toDateString()])
            ->whereIn('enrolments.status', [EnrolmentStatus::Withdrawn->value, EnrolmentStatus::TransferredOut->value])
            ->selectRaw('streams.school_class_id AS class_id, COUNT(DISTINCT enrolments.student_id) AS n')->groupBy('streams.school_class_id')->toBase()->pluck('n', 'class_id');

        $classes = [];
        foreach (SchoolClass::orderBy('sequence')->get() as $class) {
            $rows = $onRoll->where('class_id', $class->id);
            $row = [
                'label' => $class->name, 'class_id' => $class->id,
                'girls' => (int) $rows->where('gender', Gender::Female->value)->sum('n'),
                'boys' => (int) $rows->where('gender', Gender::Male->value)->sum('n'),
                'unknown' => (int) $rows->whereNotIn('gender', [Gender::Female->value, Gender::Male->value])->sum('n'),
                'joined' => (int) ($joined[$class->id] ?? 0), 'left' => (int) ($left[$class->id] ?? 0),
            ];
            if ($row['girls'] + $row['boys'] + $row['unknown'] + $row['left'] > 0) {
                $classes[] = $row;
            }
        }
        $totals = [];
        foreach (['girls', 'boys', 'unknown', 'joined', 'left'] as $key) {
            $totals[$key] = array_sum(array_column($classes, $key));
        }

        // Applications received during the term's academic year, by where they stand now.
        $year = $term->academicYear;
        $byStatus = AdmissionApplication::whereBetween('created_at', [$year->starts_on->startOfDay(), $year->ends_on->endOfDay()])
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->toBase()->pluck('n', 'status');
        // "Received" is the parent's word for a new application; here it is one waiting for a decision.
        $applications = array_map(fn (ApplicationStatus $s) => ['label' => $s === ApplicationStatus::Submitted ? 'Waiting for a decision' : $s->label(), 'status' => $s->value, 'count' => (int) ($byStatus[$s->value] ?? 0)], self::PIPELINE);

        $meetings = [];
        foreach (PtaMeeting::whereBetween('meets_on', [$term->starts_on->toDateString(), $term->ends_on->toDateString()])->orderBy('meets_on')->get() as $m) {
            $b = PtaBooking::where('pta_meeting_id', $m->id)->toBase()
                ->selectRaw('SUM(guardian_id IS NOT NULL) AS booked, SUM(guardian_id IS NULL) AS walk_ins, SUM(attended_at IS NOT NULL) AS came')->first();
            $all = (int) ($b->booked ?? 0) + (int) ($b->walk_ins ?? 0);
            $meetings[] = [
                'title' => $m->title, 'when' => $m->when(), 'past' => $m->meets_on->lt($today),
                'booked' => (int) ($b->booked ?? 0), 'walk_ins' => (int) ($b->walk_ins ?? 0), 'came' => (int) ($b->came ?? 0),
                'turnout' => $m->meets_on->lt($today) && $all > 0 ? round((int) $b->came * 100 / $all, 1) : null,
            ];
        }

        return [
            'classes' => $classes,
            'totals' => $totals,
            'applications' => $applications,
            'received' => (int) $byStatus->sum(),
            'admitted' => (int) ($byStatus[ApplicationStatus::Admitted->value] ?? 0),
            'meetings' => $meetings,
        ];
    }
}
