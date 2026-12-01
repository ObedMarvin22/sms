<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A parent's online application for a child (Sprint 11). The tracking key is shown to the
 * parent once and stored only as a hash.
 *
 * @property int $id
 * @property int $admission_intake_id
 * @property string $reference e.g. "GA-APP-2027-0001"
 * @property string $tracking_hash
 * @property ApplicationStatus $status
 * @property CarbonImmutable|null $interview_at
 * @property string|null $status_note the school's note to the parent with the last decision
 * @property CarbonImmutable|null $status_changed_at
 * @property int|null $status_changed_by
 * @property string $first_name
 * @property string $last_name
 * @property string|null $other_names
 * @property CarbonImmutable $date_of_birth
 * @property Gender $gender
 * @property string|null $previous_school
 * @property int|null $programme_id
 * @property int|null $student_id the student once admitted
 * @property string $guardian_name
 * @property GuardianRelationship $relationship
 * @property string $phone +233…
 * @property string|null $email
 * @property string|null $address
 * @property Money $fee
 * @property CarbonImmutable|null $fee_paid_at
 * @property string|null $fee_method a PaymentMethod value
 * @property string|null $fee_reference
 * @property int|null $fee_recorded_by
 * @property CarbonImmutable $phone_verified_at
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable $created_at
 * @property-read string $child_name
 * @property-read AdmissionIntake $intake
 * @property-read Programme|null $programme
 * @property-read Student|null $student
 * @property-read Collection<int, AdmissionDocument> $documents
 */
class AdmissionApplication extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = [
        'admission_intake_id', 'reference', 'tracking_hash', 'status', 'first_name', 'last_name', 'other_names',
        'date_of_birth', 'gender', 'previous_school', 'programme_id', 'guardian_name', 'relationship', 'phone',
        'email', 'address', 'fee', 'phone_verified_at', 'submitted_at',
    ];

    /** @var list<string> */
    protected $hidden = ['tracking_hash'];

    /**
     * @return BelongsTo<AdmissionIntake, $this>
     */
    public function intake(): BelongsTo
    {
        return $this->belongsTo(AdmissionIntake::class, 'admission_intake_id');
    }

    /**
     * @return BelongsTo<Programme, $this>
     */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return HasMany<AdmissionDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(AdmissionDocument::class);
    }

    /**
     * A fee is asked for and not yet paid.
     */
    public function feeDue(): bool
    {
        return ! $this->fee->isZero() && $this->fee_paid_at === null;
    }

    public function getChildNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * The tracking key matches (compared in constant time).
     */
    public function hasTrackingKey(string $key): bool
    {
        return $key !== '' && hash_equals($this->tracking_hash, hash('sha256', $key));
    }

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'gender' => Gender::class,
            'relationship' => GuardianRelationship::class,
            'date_of_birth' => 'immutable_date',
            'fee' => MoneyCast::class,
            'fee_paid_at' => 'immutable_datetime',
            'interview_at' => 'immutable_datetime',
            'status_changed_at' => 'immutable_datetime',
            'phone_verified_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('admissions')->logOnly(['status', 'reference'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
