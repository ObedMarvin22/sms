<?php

namespace App\Actions\Hr;

use App\Enums\LeaveStatus;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\LeaveRequest;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Support\Settings\SchoolSettings;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Staff sign-in (Sprint 14, step 5; Obed's choice D). Each member of staff signs in once a day
 * from their dashboard, and out when they leave; after the school's late time they are late. HR
 * staff record or correct a day for someone, with a reason, logged. The board shows everyone:
 * in, late, on approved leave, or not in.
 */
class StaffSignIn
{
    public const NOTE_MAX = 200;

    public function __construct(private CurrentSchool $currentSchool) {}

    public function signIn(User $user): StaffAttendance
    {
        $staff = $this->own($user);
        $now = CarbonImmutable::now();
        if (StaffAttendance::where('staff_id', $staff->id)->whereDate('date', $now)->exists()) {
            throw ValidationException::withMessages(['sign_in' => 'You have already signed in today.']);
        }
        try {
            $row = StaffAttendance::create(['staff_id' => $staff->id, 'date' => $now->toDateString(), 'signed_in_at' => $now, 'late' => $this->isLate($now)]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['sign_in' => 'You have already signed in today.']);
        }

        return $row;
    }

    public function signOut(User $user): StaffAttendance
    {
        $staff = $this->own($user);
        $row = StaffAttendance::where('staff_id', $staff->id)->whereDate('date', today())->first()
            ?? throw ValidationException::withMessages(['sign_in' => 'Sign in first.']);
        if ($row->signed_out_at !== null) {
            throw ValidationException::withMessages(['sign_in' => 'You have already signed out today.']);
        }
        $row->forceFill(['signed_out_at' => now()])->save();

        return $row;
    }

    /**
     * HR staff record a day for someone who could not sign in (or correct the time), with a reason.
     */
    public function record(User $by, Staff $staff, string $date, string $time, string $note): StaffAttendance
    {
        if (! $by->can(PermissionKey::HrManage->value)) {
            throw new AuthorizationException('Only staff who manage HR can record sign-ins.');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || CarbonImmutable::parse($date)->gt(today())) {
            throw ValidationException::withMessages(['date' => 'Choose today or an earlier day.']);
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw ValidationException::withMessages(['time' => 'Enter a time like 07:20.']);
        }
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['note' => 'Say why, e.g. "Signed the book at the gate; phone off".']);
        }
        $at = CarbonImmutable::parse("{$date} {$time}");
        $row = StaffAttendance::firstOrNew(['staff_id' => $staff->id, 'date' => $date]);
        $old = $row->exists ? $row->signed_in_at->format('H:i') : null;
        $row->fill(['signed_in_at' => $at, 'late' => $this->isLate($at), 'note' => $note, 'recorded_by' => $by->id])->save();
        activity('staff')->performedOn($staff)->causedBy($by)->event('sign_in_recorded')
            ->withProperties(['date' => $date, 'from' => $old, 'to' => $time, 'note' => $note])->log('sign-in recorded by HR');

        return $row;
    }

    /**
     * Everyone working here on a day: signed in (late or not), on approved leave, or not in.
     *
     * @return list<array{staff: Staff, state: 'in'|'late'|'leave'|'out', row: StaffAttendance|null, leave: string|null}>
     */
    public function board(CarbonImmutable $day): array
    {
        $rows = StaffAttendance::whereDate('date', $day)->get()->keyBy('staff_id');
        $leave = LeaveRequest::with('type')->where('status', LeaveStatus::Approved->value)
            ->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->get()->keyBy('staff_id');
        $board = [];
        foreach (Staff::where('status', StaffStatus::Active->value)->orderBy('first_name')->orderBy('last_name')->get() as $s) {
            $row = $rows->get($s->id);
            $state = match (true) {
                $row !== null => $row->late ? 'late' : 'in',
                $leave->has($s->id) => 'leave',
                default => 'out',
            };
            $board[] = ['staff' => $s, 'state' => $state, 'row' => $row, 'leave' => $leave->get($s->id)?->type->name];
        }

        return $board;
    }

    public function lateAfter(?School $school = null): string
    {
        return (string) SchoolSettings::for($school ?? $this->currentSchool->require())->get('staff_late_after');
    }

    /**
     * Sets the school's late time (HR staff), logged.
     */
    public function setLateAfter(User $by, string $time): void
    {
        if (! $by->can(PermissionKey::HrManage->value)) {
            throw new AuthorizationException('Only staff who manage HR can change this.');
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw ValidationException::withMessages(['late_after' => 'Enter a time like 07:30.']);
        }
        $school = $this->currentSchool->require();
        $old = $this->lateAfter($school);
        $school->settings = [...($school->settings ?? []), 'staff_late_after' => $time];
        $school->save();
        activity('schools')->performedOn($school)->causedBy($by)->event('staff_late_after_set')
            ->withProperties(['old' => $old, 'new' => $time])->log('staff late time changed');
    }

    private function isLate(CarbonImmutable $at): bool
    {
        return $at->format('H:i') > $this->lateAfter();
    }

    private function own(User $user): Staff
    {
        $staff = Staff::where('user_id', $user->id)->where('status', StaffStatus::Active->value)->first();
        if ($staff === null) {
            throw new AuthorizationException('Only staff working here sign in.');
        }

        return $staff;
    }
}
