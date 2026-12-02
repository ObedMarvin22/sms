<?php

namespace App\Actions\Analytics;

use App\Actions\Attendance\AttendanceRules;
use App\Enums\AttendanceStatus;
use App\Enums\CalendarEventKind;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\CalendarEvent;
use App\Models\Enrolment;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Term;
use App\Support\Analytics\Figure;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Attendance for the dashboards (Sprint 13), counted the way the registers and Today's
 * attendance count it: a mark of present or late is "in"; the rate is those over every mark
 * made. Days with no register are left out, never counted as absent.
 */
class AttendanceFigures
{
    /**
     * @return array{present: int, total: int, rate: float|null}
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to, ?int $classId = null): array
    {
        $rows = $this->records($from, $to, $classId)
            ->selectRaw('attendance_records.status, COUNT(*) AS n')->groupBy('attendance_records.status')
            ->toBase()->pluck('n', 'status');
        $present = (int) ($rows[AttendanceStatus::Present->value] ?? 0) + (int) ($rows[AttendanceStatus::Late->value] ?? 0);
        $total = (int) $rows->sum();

        return ['present' => $present, 'total' => $total, 'rate' => Figure::rate($present, $total)];
    }

    /**
     * The rate for each week of a term so far (Monday starts), null for a week with no register.
     *
     * @return list<array{start: string, rate: float|null, present: int, total: int}>
     */
    public function weekly(Term $term, ?int $classId = null, ?int $streamId = null): array
    {
        $end = CarbonImmutable::today()->min($term->ends_on);
        $first = $term->starts_on->startOfWeek();
        if ($end->lt($term->starts_on)) {
            return [];
        }
        $byWeek = $this->records($term->starts_on, $end, $classId, $streamId)
            ->selectRaw('attendance_sessions.date AS day, attendance_records.status, COUNT(*) AS n')
            ->groupBy('attendance_sessions.date', 'attendance_records.status')->toBase()->get();

        $weeks = [];
        for ($start = $first; $start->lte($end); $start = $start->addWeek()) {
            $weeks[$start->toDateString()] = ['start' => $start->toDateString(), 'present' => 0, 'total' => 0];
        }
        foreach ($byWeek as $row) {
            $key = CarbonImmutable::parse((string) $row->day)->startOfWeek()->toDateString();
            if (! isset($weeks[$key])) {
                continue;
            }
            $weeks[$key]['total'] += (int) $row->n;
            if (AttendanceStatus::from((string) $row->status)->isPresent()) {
                $weeks[$key]['present'] += (int) $row->n;
            }
        }

        return array_values(array_map(fn (array $w) => [...$w, 'rate' => Figure::rate($w['present'], $w['total'])], $weeks));
    }

    /**
     * Classes (streams) with pupils on roll and no register taken today, on a school day.
     */
    public function missingToday(): int
    {
        $today = CarbonImmutable::today();
        if (! AttendanceRules::isSchoolDay($today)) {
            return 0;
        }
        $taken = AttendanceSession::whereDate('date', $today)->whereNotNull('taken_at')->pluck('stream_id');

        return Enrolment::where('is_current', true)->whereNotIn('stream_id', $taken)->distinct()->count('stream_id');
    }

    /**
     * Weekdays in the range that fall in a term and are not a holiday or closure, as dates.
     * Two queries for the whole range (the same rule as AttendanceRules::isSchoolDay).
     *
     * @return list<string>
     */
    public function schoolDays(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $terms = Term::whereDate('ends_on', '>=', $from)->whereDate('starts_on', '<=', $to)->get(['starts_on', 'ends_on']);
        $closed = CalendarEvent::whereIn('kind', [CalendarEventKind::Holiday->value, CalendarEventKind::Closure->value])
            ->whereDate('ends_on', '>=', $from)->whereDate('starts_on', '<=', $to)->get(['starts_on', 'ends_on']);

        $days = [];
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $inTerm = $terms->contains(fn (Term $t) => $day->betweenIncluded($t->starts_on, $t->ends_on));
            $isClosed = $closed->contains(fn (CalendarEvent $e) => $day->betweenIncluded($e->starts_on, $e->ends_on));
            if (! $day->isWeekend() && $inTerm && ! $isClosed) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }

    /**
     * Each class (stream) by week: its rate, and the school days it had no register (up to
     * yesterday: today's register may still be coming).
     *
     * @return list<array{stream_id: int, stream: string, sequence: int, weeks: array<string, float|null>, rate: float|null, missing: int, late: int}>
     */
    public function byStream(Term $term, ?int $classId = null): array
    {
        $end = CarbonImmutable::today()->min($term->ends_on);
        if ($end->lt($term->starts_on)) {
            return [];
        }
        $marks = $this->records($term->starts_on, $end, null)
            ->when($classId !== null, fn ($q) => $q->join('streams as s', 's.id', '=', 'attendance_sessions.stream_id')->where('s.school_class_id', $classId))
            ->selectRaw('attendance_sessions.stream_id, attendance_sessions.date AS day, attendance_records.status, COUNT(*) AS n')
            ->groupBy('attendance_sessions.stream_id', 'attendance_sessions.date', 'attendance_records.status')->toBase()->get()
            ->groupBy('stream_id');
        $taken = AttendanceSession::whereBetween('date', [$term->starts_on->toDateString(), $end->toDateString()])->whereNotNull('taken_at')
            ->get(['stream_id', 'date'])->groupBy('stream_id')->map(fn ($s) => $s->map(fn (AttendanceSession $x) => $x->date->toDateString())->all());
        $days = $this->schoolDays($term->starts_on, CarbonImmutable::yesterday()->min($term->ends_on));

        $streams = Stream::query()->select('streams.*')->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->when($classId !== null, fn ($q) => $q->where('streams.school_class_id', $classId))
            ->whereIn('streams.id', Enrolment::where('is_current', true)->select('stream_id'))
            ->with('schoolClass')->orderBy('school_classes.sequence')->orderBy('streams.name')->get();

        $rows = [];
        foreach ($streams as $stream) {
            $weeks = [];
            for ($w = $term->starts_on->startOfWeek(); $w->lte($end); $w = $w->addWeek()) {
                $weeks[$w->toDateString()] = ['present' => 0, 'total' => 0];
            }
            $present = $total = $late = 0;
            foreach ($marks->get($stream->id, collect()) as $row) {
                $key = CarbonImmutable::parse((string) $row->day)->startOfWeek()->toDateString();
                $in = AttendanceStatus::from((string) $row->status)->isPresent();
                $weeks[$key]['total'] = ($weeks[$key]['total'] ?? 0) + (int) $row->n;
                $weeks[$key]['present'] = ($weeks[$key]['present'] ?? 0) + ($in ? (int) $row->n : 0);
                $total += (int) $row->n;
                $present += $in ? (int) $row->n : 0;
                $late += $row->status === AttendanceStatus::Late->value ? (int) $row->n : 0;
            }
            $rows[] = [
                'stream_id' => $stream->id,
                'stream' => $stream->full_name,
                'sequence' => $stream->schoolClass->sequence,
                'weeks' => array_map(fn (array $w) => Figure::rate($w['present'], $w['total']), $weeks),
                'rate' => Figure::rate($present, $total),
                'missing' => count(array_diff($days, $taken->get($stream->id, []))),
                'late' => $late,
            ];
        }

        return $rows;
    }

    /**
     * Each pupil on roll with their marks this term: days marked, in (present or late), late,
     * absent and excused, and their rate. Pupils with no marks yet are left out.
     *
     * @return list<array{student_id: int, name: string, stream: string, marked: int, present: int, late: int, absent: int, excused: int, rate: float}>
     */
    public function byPupil(Term $term, ?int $classId = null, ?int $streamId = null): array
    {
        $end = CarbonImmutable::today()->min($term->ends_on);
        if ($end->lt($term->starts_on)) {
            return [];
        }
        $marks = $this->records($term->starts_on, $end, $classId, $streamId)
            ->selectRaw('attendance_records.student_id, attendance_records.status, COUNT(*) AS n')
            ->groupBy('attendance_records.student_id', 'attendance_records.status')->toBase()->get()->groupBy('student_id');
        $students = Student::with('currentEnrolment.stream')->whereIn('id', $marks->keys())->get()->keyBy('id');

        $rows = [];
        foreach ($marks as $studentId => $counts) {
            $student = $students->get($studentId);
            if ($student === null) {
                continue; // left the school since
            }
            $by = $counts->pluck('n', 'status')->map(fn ($n) => (int) $n);
            $present = ($by[AttendanceStatus::Present->value] ?? 0) + ($by[AttendanceStatus::Late->value] ?? 0);
            $marked = (int) $by->sum();
            $rows[] = [
                'student_id' => (int) $studentId,
                'name' => $student->full_name,
                'stream' => $student->currentEnrolment->stream->full_name ?? '—',
                'marked' => $marked,
                'present' => $present,
                'late' => $by[AttendanceStatus::Late->value] ?? 0,
                'absent' => $by[AttendanceStatus::Absent->value] ?? 0,
                'excused' => $by[AttendanceStatus::Excused->value] ?? 0,
                'rate' => (float) Figure::rate($present, $marked),
            ];
        }

        return $rows;
    }

    /**
     * @return Builder<AttendanceRecord>
     */
    private function records(CarbonImmutable $from, CarbonImmutable $to, ?int $classId, ?int $streamId = null): Builder
    {
        return AttendanceRecord::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereBetween('attendance_sessions.date', [$from->toDateString(), $to->toDateString()])
            ->when($classId !== null, fn ($q) => $q->join('streams', 'streams.id', '=', 'attendance_sessions.stream_id')->where('streams.school_class_id', $classId))
            ->when($streamId !== null, fn ($q) => $q->where('attendance_sessions.stream_id', $streamId));
    }
}
