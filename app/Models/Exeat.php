<?php

namespace App\Models;

use App\Enums\ExeatStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A boarder's leave from school, asked for by a parent and decided by the house master or a
 * head (SPEC section 12). Never deleted.
 *
 * @property int $id
 * @property int $student_id
 * @property int $guardian_id Who asked.
 * @property CarbonImmutable $leaves_at
 * @property CarbonImmutable $returns_at
 * @property string $reason
 * @property int|null $collector_guardian_id
 * @property int|null $collector_pickup_person_id
 * @property string $collector_name
 * @property ExeatStatus $status
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_note
 * @property int|null $pickup_id
 * @property CarbonImmutable|null $left_at
 * @property CarbonImmutable|null $returned_at
 * @property int|null $return_recorded_by
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read Guardian $guardian
 * @property-read User|null $decider
 */
class Exeat extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['student_id', 'guardian_id', 'leaves_at', 'returns_at', 'reason', 'collector_guardian_id', 'collector_pickup_person_id', 'collector_name', 'status'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Exeats are never deleted.'));
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Out of school and past the time they were due back.
     */
    public function isOverdue(): bool
    {
        return $this->status === ExeatStatus::Out && $this->returns_at->isPast();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('boarding')
            ->logOnly(['student_id', 'leaves_at', 'returns_at', 'collector_name', 'status', 'decided_by', 'decision_note', 'left_at', 'returned_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExeatStatus::class,
            'leaves_at' => 'immutable_datetime',
            'returns_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
            'returned_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
