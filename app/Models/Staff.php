<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\PayMethod;
use App\Enums\StaffKind;
use App\Enums\StaffStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Someone who works at the school. user_id is null when they have no login.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $staff_number
 * @property string $first_name
 * @property string $last_name
 * @property string|null $other_names
 * @property Gender|null $gender
 * @property string|null $phone +233XXXXXXXXX
 * @property string|null $email
 * @property string|null $job_title
 * @property CarbonImmutable|null $employed_on
 * @property StaffStatus $status
 * @property array{start: string, end: string, weekends: bool}|null $chat_quiet_hours Null: the school's.
 * @property CarbonImmutable|null $left_on the day they left (from Sprint 15)
 * @property StaffKind $kind
 * @property string|null $department
 * @property string|null $grade
 * @property CarbonImmutable|null $probation_ends_on
 * @property CarbonImmutable|null $contract_ends_on
 * @property list<array{name: string, institution: string, year: string}>|null $qualifications
 * @property string|null $next_of_kin_name
 * @property string|null $next_of_kin_relationship
 * @property string|null $next_of_kin_phone
 * @property PayMethod|null $pay_method
 * @property string|null $bank_name
 * @property string|null $bank_branch
 * @property string|null $date_of_birth encrypted, "Y-m-d"
 * @property string|null $ghana_card encrypted
 * @property string|null $ssnit_number encrypted
 * @property string|null $address encrypted
 * @property string|null $bank_account encrypted
 * @property string|null $momo_number encrypted
 * @property-read string $full_name
 * @property-read User|null $user
 */
#[Fillable(['staff_number', 'first_name', 'last_name', 'other_names', 'gender', 'phone', 'email', 'job_title', 'employed_on'])]
class Staff extends Model
{
    use BelongsToSchool;

    /** @use HasFactory<StaffFactory> */
    use HasFactory;

    use LogsActivity;
    use SoftDeletes;

    protected $table = 'staff';

    /**
     * Matches the column default, so a freshly created model knows it is active.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'active', 'kind' => 'permanent'];

    /**
     * Private details (Sprint 14, Obed's choice B): encrypted at rest, shown only to staff who
     * manage HR and to the person themself, and never written to the activity log as values.
     */
    public const PRIVATE = ['date_of_birth', 'ghana_card', 'ssnit_number', 'address', 'bank_account', 'momo_number'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TeachingAssignment, $this>
     */
    public function teachingAssignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.($this->other_names ? $this->other_names.' ' : '').$this->last_name);
    }

    public function isActive(): bool
    {
        return $this->status === StaffStatus::Active;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('staff')
            ->logOnly(['staff_number', 'first_name', 'last_name', 'other_names', 'phone', 'email', 'job_title', 'status', 'user_id',
                'kind', 'department', 'grade', 'probation_ends_on', 'contract_ends_on', 'pay_method']) // never the private ones
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'chat_quiet_hours' => 'array',
            'gender' => Gender::class,
            'status' => StaffStatus::class,
            'employed_on' => 'immutable_date',
            'kind' => StaffKind::class,
            'pay_method' => PayMethod::class,
            'probation_ends_on' => 'immutable_date',
            'left_on' => 'immutable_date',
            'contract_ends_on' => 'immutable_date',
            'qualifications' => 'array',
            'date_of_birth' => 'encrypted',
            'ghana_card' => 'encrypted',
            'ssnit_number' => 'encrypted',
            'address' => 'encrypted',
            'bank_account' => 'encrypted',
            'momo_number' => 'encrypted',
        ];
    }
}
