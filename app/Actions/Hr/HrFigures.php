<?php

namespace App\Actions\Hr;

use App\Enums\LeaveStatus;
use App\Enums\StaffKind;
use App\Enums\StaffStatus;
use App\Models\AcademicYear;
use App\Models\LeaveRequest;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffDocument;
use Carbon\CarbonImmutable;

/**
 * The HR overview (Sprint 14, step 6): who works here, dates coming up, leave taken and how
 * staff sign in. No private details.
 */
class HrFigures
{
    /**
     * Contracts, probations and documents ending in the next $days days (or ended in the last 30
     * and not dealt with), for people still working here, soonest first.
     *
     * @return list<array{staff: Staff, what: string, on: CarbonImmutable, past: bool}>
     */
    public function comingUp(int $days = 60): array
    {
        $today = CarbonImmutable::today();
        $from = $today->subDays(30)->toDateString();
        $to = $today->addDays($days)->toDateString();
        $items = [];
        $staff = Staff::where('status', StaffStatus::Active->value)
            ->where(fn ($q) => $q->whereBetween('contract_ends_on', [$from, $to])->orWhereBetween('probation_ends_on', [$from, $to]))->get();
        foreach ($staff as $s) {
            foreach (['contract_ends_on' => 'Contract ends', 'probation_ends_on' => 'Probation ends'] as $field => $what) {
                $on = $s->getAttribute($field);
                if ($on instanceof CarbonImmutable && $on->betweenIncluded($from, $to)) {
                    $items[] = ['staff' => $s, 'what' => $what, 'on' => $on, 'past' => $on->lt($today)];
                }
            }
        }
        foreach (StaffDocument::with('staff')->whereBetween('expires_on', [$from, $to])->whereHas('staff', fn ($q) => $q->where('status', StaffStatus::Active->value))->get() as $d) {
            if ($d->expires_on !== null) {
                $items[] = ['staff' => $d->staff, 'what' => "{$d->label} expires", 'on' => $d->expires_on, 'past' => $d->expires_on->lt($today)];
            }
        }
        usort($items, fn ($a, $b) => [$a['on'], $a['staff']->full_name] <=> [$b['on'], $b['staff']->full_name]);

        return $items;
    }

    /**
     * @return array{total: int, kinds: list<array{label: string, count: int}>, departments: list<array{label: string, count: int}>}
     */
    public function headcount(): array
    {
        $staff = Staff::where('status', StaffStatus::Active->value)->get(['kind', 'department']);
        $kinds = array_values(array_filter(array_map(fn (StaffKind $k) => ['label' => $k->label(), 'count' => $staff->where('kind', $k)->count()], StaffKind::cases()), fn ($k) => $k['count'] > 0));
        $departments = array_values($staff->groupBy(fn (Staff $s) => $s->department ?? 'No department')->map(fn ($g, $name) => ['label' => (string) $name, 'count' => $g->count()])
            ->sortByDesc('count')->all());

        return ['total' => $staff->count(), 'kinds' => $kinds, 'departments' => $departments];
    }

    /**
     * Days of approved leave taken this academic year, by kind, and requests waiting.
     *
     * @return array{byType: list<array{label: string, days: int}>, waiting: int, awayToday: int}
     */
    public function leave(?AcademicYear $year): array
    {
        $today = CarbonImmutable::today();
        $byType = $year === null ? [] : array_values(LeaveRequest::with('type')->where(['academic_year_id' => $year->id, 'status' => LeaveStatus::Approved->value])->get()
            ->groupBy('leave_type_id')->map(fn ($g) => ['label' => $g->first()->type->name, 'days' => (int) $g->sum('days')])->sortByDesc('days')->all());

        return [
            'byType' => $byType,
            'waiting' => LeaveRequest::where('status', LeaveStatus::Pending->value)->count(),
            'awayToday' => LeaveRequest::where('status', LeaveStatus::Approved->value)->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->distinct()->count('staff_id'),
        ];
    }

    /**
     * Sign-ins over the last $days days: how many, and the share that were on time.
     *
     * @return array{today: int, count: int, onTime: float|null}
     */
    public function signIns(int $days = 30): array
    {
        $rows = StaffAttendance::whereDate('date', '>=', CarbonImmutable::today()->subDays($days))->get(['late', 'date']);

        return [
            'today' => $rows->filter(fn (StaffAttendance $r) => $r->date->isToday())->count(),
            'count' => $rows->count(),
            'onTime' => $rows->isEmpty() ? null : round($rows->where('late', false)->count() * 100 / $rows->count(), 1),
        ];
    }
}
