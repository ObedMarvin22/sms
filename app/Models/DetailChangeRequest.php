<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A parent's request to change details, approved or declined by the school.
 *
 * @property int $id
 * @property int $guardian_id
 * @property int|null $student_id Null for the guardian's own contact details.
 * @property string $kind "contact", "emergency" or "medical"
 * @property array<string, mixed> $proposed
 * @property array<string, mixed> $current What it replaces, when asked.
 * @property string $status "pending", "approved" or "declined"
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property-read Guardian $guardian
 * @property-read Student|null $student
 * @property-read User|null $decider
 */
class DetailChangeRequest extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    public const KINDS = ['contact', 'emergency', 'medical'];

    /** @var list<string> */
    protected $fillable = ['guardian_id', 'student_id', 'kind', 'proposed', 'current', 'status'];

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('students')->logOnly(['guardian_id', 'student_id', 'kind', 'status', 'decided_by'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'proposed' => 'array',
            'current' => 'array',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
