<?php

namespace App\Actions\Hr;

use App\Enums\LeaveStatus;
use App\Models\AcademicYear;
use App\Models\LeaveEntitlement;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Leave balances (Sprint 14, step 3): for one person and one academic year (the leave year),
 * each type they can take: their days (the type's, or their own entitlement), days carried over,
 * days taken (approved) and waiting (pending), and what is left. A balance never goes below zero:
 * requests that would are refused (step 4).
 */
class LeaveBalances
{
    /**
     * @return list<array{type: LeaveType, days: int|null, carried: int, taken: int, pending: int, left: int|null, own: bool}>
     */
    public function for(Staff $staff, AcademicYear $year): array
    {
        $types = LeaveType::where('active', true)->orderBy('sequence')->get()->filter(fn (LeaveType $t) => $t->appliesTo($staff));
        $entitlements = LeaveEntitlement::where(['staff_id' => $staff->id, 'academic_year_id' => $year->id])->get()->keyBy('leave_type_id');
        $used = LeaveRequest::where(['staff_id' => $staff->id, 'academic_year_id' => $year->id])
            ->whereIn('status', [LeaveStatus::Approved->value, LeaveStatus::Pending->value])
            ->selectRaw('leave_type_id, status, SUM(days) AS days')->groupBy('leave_type_id', 'status')->toBase()->get();

        $rows = [];
        foreach ($types as $type) {
            $own = $entitlements->get($type->id);
            $days = $own->days ?? $type->days_per_year;
            $carried = $type->limited() ? (int) ($own->carried ?? 0) : 0;
            $taken = (int) $used->where('leave_type_id', $type->id)->where('status', LeaveStatus::Approved->value)->sum('days');
            $pending = (int) $used->where('leave_type_id', $type->id)->where('status', LeaveStatus::Pending->value)->sum('days');
            $rows[] = [
                'type' => $type, 'days' => $days, 'carried' => $carried, 'taken' => $taken, 'pending' => $pending,
                'left' => $days === null ? null : max(0, $days + $carried - $taken - $pending),
                'own' => $own !== null && ($own->days !== null || $own->carried > 0),
            ];
        }

        return $rows;
    }

    /**
     * Sets a person's days for a year (null: the type's) and days carried over. Never below
     * what they have already taken or asked for.
     */
    public function set(User $by, Staff $staff, LeaveType $type, AcademicYear $year, ?int $days, int $carried): LeaveEntitlement
    {
        SaveStaffFile::authorize($by);
        if (! $type->limited()) {
            throw ValidationException::withMessages(['days' => "{$type->name} has no limit to change."]);
        }
        if (($days !== null && ($days < 0 || $days > 366)) || $carried < 0 || $carried > max($type->carry_over_max, 0)) {
            throw ValidationException::withMessages([$carried > $type->carry_over_max ? 'carried' : 'days' => $carried > $type->carry_over_max
                ? "Up to {$type->carry_over_max} days of {$type->name} can be carried over."
                : 'Enter 0 to 366 days.']);
        }
        $row = collect($this->for($staff, $year))->first(fn ($r) => $r['type']->id === $type->id);
        $used = ($row['taken'] ?? 0) + ($row['pending'] ?? 0);
        if (($days ?? (int) $type->days_per_year) + $carried < $used) {
            throw ValidationException::withMessages(['days' => "{$staff->first_name} has already taken or asked for {$used} days of {$type->name} this year."]);
        }

        return LeaveEntitlement::updateOrCreate(
            ['staff_id' => $staff->id, 'leave_type_id' => $type->id, 'academic_year_id' => $year->id],
            ['days' => $days, 'carried' => $carried],
        );
    }
}
