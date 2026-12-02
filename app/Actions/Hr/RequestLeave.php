<?php

namespace App\Actions\Hr;

use App\Enums\LeaveStatus;
use App\Enums\PermissionKey;
use App\Enums\StaffStatus;
use App\Models\AcademicYear;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Staff;
use App\Models\User;
use App\Notifications\LeaveDecided;
use App\Notifications\LeaveRequested;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asking for leave, deciding and cancelling (Sprint 14, step 4). A member of staff asks for their
 * own leave (staff who manage HR can ask for anyone); staff who approve leave decide, but never
 * their own. A balance never goes below zero: a request for more than is left is refused, and a
 * waiting request already counts against the balance, so approving it cannot overdraw. Leave
 * cannot overlap the person's other leave. Each step is
 * logged and emailed: the request to those who approve, the decision to the person.
 */
class RequestLeave
{
    public const BACKDATE_DAYS = 14; // sick leave is often asked for afterwards

    public const REASON_MAX = 300;

    public function __construct(private CurrentSchool $currentSchool) {}

    public function ask(User $by, Staff $staff, int $typeId, string $from, string $to, string $reason = ''): LeaveRequest
    {
        $hr = $by->can(PermissionKey::HrManage->value);
        if (! $hr && ! StaffFileAccess::isSelf($by, $staff)) {
            throw new AuthorizationException('You can only ask for your own leave.');
        }
        if ($staff->status !== StaffStatus::Active) {
            throw ValidationException::withMessages(['staff' => "{$staff->full_name} no longer works here."]);
        }
        $type = LeaveType::where('active', true)->find($typeId);
        if ($type === null || ! $type->appliesTo($staff)) {
            throw ValidationException::withMessages(['leave_type_id' => 'Choose a kind of leave.']);
        }
        [$start, $end] = $this->dates($from, $to, $hr);
        $year = AcademicYear::whereDate('starts_on', '<=', $start)->whereDate('ends_on', '>=', $start)->first()
            ?? throw ValidationException::withMessages(['starts_on' => 'Choose dates inside an academic year.']);
        if ($end->gt($year->ends_on)) {
            throw ValidationException::withMessages(['ends_on' => 'Ask for leave in each academic year separately; this year ends '.$year->ends_on->format('j M Y').'.']);
        }
        $days = LeaveDays::count($type, $start, $end);
        if ($days === 0) {
            throw ValidationException::withMessages(['ends_on' => 'Those dates are all weekends or school holidays: no leave is needed.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) > self::REASON_MAX) {
            throw ValidationException::withMessages(['reason' => 'Keep the reason under '.self::REASON_MAX.' characters.']);
        }

        $request = DB::transaction(function () use ($by, $staff, $type, $year, $start, $end, $days, $reason): LeaveRequest {
            Staff::whereKey($staff->id)->lockForUpdate()->first(); // one request at a time per person
            $this->assertNoOverlap($staff, $start, $end);
            $this->assertEnoughLeft($staff, $type, $year, $days);
            $request = LeaveRequest::create([
                'staff_id' => $staff->id, 'leave_type_id' => $type->id, 'academic_year_id' => $year->id,
                'starts_on' => $start, 'ends_on' => $end, 'days' => $days, 'reason' => $reason === '' ? null : $reason, 'requested_by' => $by->id,
            ]);
            activity('leave')->performedOn($request)->causedBy($by)->event('requested')
                ->withProperties(['staff_id' => $staff->id, 'type' => $type->name, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(), 'days' => $days])->log('leave requested');

            return $request;
        });

        $notice = new LeaveRequested($this->currentSchool->require(), $request->load(['staff', 'type']));
        foreach ($this->approvers($staff) as $approver) {
            $approver->notify($notice);
        }

        return $request;
    }

    public function decide(User $by, LeaveRequest $request, bool $approve, string $note = ''): LeaveRequest
    {
        if (! $by->can(PermissionKey::LeaveApprove->value)) {
            throw new AuthorizationException('Only staff who approve leave can decide.');
        }
        if (StaffFileAccess::isSelf($by, $request->staff)) {
            throw new AuthorizationException('Someone else must decide your own leave.');
        }
        $note = trim($note);
        if (! $approve && $note === '') {
            throw ValidationException::withMessages(['note' => 'Say why, so they know.']);
        }
        if (mb_strlen($note) > self::REASON_MAX) {
            throw ValidationException::withMessages(['note' => 'Keep the note under '.self::REASON_MAX.' characters.']);
        }

        DB::transaction(function () use ($by, $request, $approve, $note): void {
            $fresh = LeaveRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== LeaveStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'This request has already been '.mb_strtolower($fresh->status->label()).'.']);
            }
            $request->forceFill([
                'status' => $approve ? LeaveStatus::Approved : LeaveStatus::Declined,
                'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note === '' ? null : $note,
            ])->save();
            activity('leave')->performedOn($request)->causedBy($by)->event($approve ? 'approved' : 'declined')
                ->withProperties(['staff_id' => $request->staff_id, 'days' => $request->days, 'note' => $note ?: null])->log($approve ? 'leave approved' : 'leave declined');
        });

        $request->staff->user?->notify(new LeaveDecided($this->currentSchool->require(), $request->fresh(['type', 'decider']) ?? $request));

        return $request;
    }

    /**
     * The person (or HR staff) cancels leave waiting for a decision, or approved leave that has not
     * started yet. The days go back to the balance.
     */
    public function cancel(User $by, LeaveRequest $request): LeaveRequest
    {
        if (! $by->can(PermissionKey::HrManage->value) && ! StaffFileAccess::isSelf($by, $request->staff)) {
            throw new AuthorizationException('You can only cancel your own leave.');
        }
        if ($request->status === LeaveStatus::Approved && $request->starts_on->lte(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['status' => 'This leave has started. Ask the school office to change it.']);
        }
        if (! in_array($request->status, [LeaveStatus::Pending, LeaveStatus::Approved], true)) {
            throw ValidationException::withMessages(['status' => 'Only leave waiting or approved can be cancelled.']);
        }
        $was = $request->status->value;
        $request->forceFill(['status' => LeaveStatus::Cancelled])->save();
        activity('leave')->performedOn($request)->causedBy($by)->event('cancelled')
            ->withProperties(['staff_id' => $request->staff_id, 'was' => $was, 'days' => $request->days])->log('leave cancelled');

        return $request;
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function dates(string $from, string $to, bool $hr): array
    {
        foreach (['starts_on' => $from, 'ends_on' => $to] as $field => $value) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) !== 1) {
                throw ValidationException::withMessages([$field => 'Enter a date.']);
            }
        }
        $start = CarbonImmutable::parse(trim($from));
        $end = CarbonImmutable::parse(trim($to));
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['ends_on' => 'The last day must be on or after the first.']);
        }
        if (! $hr && $start->lt(CarbonImmutable::today()->subDays(self::BACKDATE_DAYS))) {
            throw ValidationException::withMessages(['starts_on' => 'Leave more than '.self::BACKDATE_DAYS.' days ago is recorded by the school office.']);
        }
        if ($start->diffInDays($end) > 200) {
            throw ValidationException::withMessages(['ends_on' => 'That is a very long stretch. Check the dates.']);
        }

        return [$start, $end];
    }

    private function assertNoOverlap(Staff $staff, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $clash = LeaveRequest::with('type')->where('staff_id', $staff->id)
            ->whereIn('status', [LeaveStatus::Pending->value, LeaveStatus::Approved->value])
            ->whereDate('starts_on', '<=', $end)->whereDate('ends_on', '>=', $start)->first();
        if ($clash !== null) {
            throw ValidationException::withMessages(['starts_on' => "{$staff->first_name} already has {$clash->type->name} {$clash->when()}."]);
        }
    }

    private function assertEnoughLeft(Staff $staff, LeaveType $type, AcademicYear $year, int $days): void
    {
        if (! $type->limited()) {
            return;
        }
        $row = collect(app(LeaveBalances::class)->for($staff, $year))->first(fn ($r) => $r['type']->id === $type->id);
        $left = (int) ($row['left'] ?? 0);
        if ($days > $left) {
            throw ValidationException::withMessages(['ends_on' => "That is {$days} days of {$type->name}, and {$left} ".($left === 1 ? 'day is' : 'days are').' left this year.']);
        }
    }

    /**
     * Who decides: staff who approve leave, other than the person themself.
     *
     * @return list<User>
     */
    private function approvers(Staff $staff): array
    {
        return array_values(User::where('school_id', $this->currentSchool->require()->id)->whereNull('deactivated_at')->get()
            ->filter(fn (User $u) => $u->id !== $staff->user_id && $u->can(PermissionKey::LeaveApprove->value))->all());
    }
}
