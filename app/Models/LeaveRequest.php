<?php

namespace App\Models;

use App\Enums\LeaveStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request for leave (Sprint 14): asked by the person (or HR for them), then approved or
 * declined by staff who approve leave. Changes are logged by the actions.
 *
 * @property int $id
 * @property int $staff_id
 * @property int $leave_type_id
 * @property int $academic_year_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property int $days
 * @property string|null $reason
 * @property LeaveStatus $status
 * @property int|null $requested_by
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property CarbonImmutable $created_at
 * @property-read Staff $staff
 * @property-read LeaveType $type
 * @property-read User|null $decider
 */
class LeaveRequest extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['staff_id', 'leave_type_id', 'academic_year_id', 'starts_on', 'ends_on', 'days', 'reason', 'requested_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return BelongsTo<LeaveType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * "Mon 2 Nov" or "Mon 2 Nov – Fri 6 Nov".
     */
    public function when(): string
    {
        return $this->starts_on->equalTo($this->ends_on) ? $this->starts_on->format('D j M')
            : $this->starts_on->format('D j M').' – '.$this->ends_on->format('D j M');
    }

    protected function casts(): array
    {
        return ['status' => LeaveStatus::class, 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'days' => 'integer', 'decided_at' => 'immutable_datetime'];
    }
}
