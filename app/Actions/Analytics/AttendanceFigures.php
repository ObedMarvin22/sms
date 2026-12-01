<?php

namespace App\Actions\Analytics;

use App\Actions\Attendance\AttendanceRules;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Enrolment;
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
    public function weekly(Term $term, ?int $classId = null): array
    {
        $end = CarbonImmutable::today()->min($term->ends_on);
        $first = $term->starts_on->startOfWeek();
        if ($end->lt($term->starts_on)) {
            return [];
        }
        $byWeek = $this->records($term->starts_on, $end, $classId)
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
     * @return Builder<AttendanceRecord>
     */
    private function records(CarbonImmutable $from, CarbonImmutable $to, ?int $classId): Builder
    {
        return AttendanceRecord::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->whereBetween('attendance_sessions.date', [$from->toDateString(), $to->toDateString()])
            ->when($classId !== null, fn ($q) => $q->join('streams', 'streams.id', '=', 'attendance_sessions.stream_id')->where('streams.school_class_id', $classId));
    }
}
