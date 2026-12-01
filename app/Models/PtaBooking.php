<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A booked slot at a PTA meeting (Sprint 12): a family with a teacher about a child.
 *
 * @property int $id
 * @property int $pta_meeting_id
 * @property int $staff_id
 * @property string $starts_at "14:10:00"
 * @property int $student_id
 * @property int|null $guardian_id null for a walk-in family
 * @property string|null $walk_in_name
 * @property string|null $topic
 * @property CarbonImmutable|null $attended_at
 * @property CarbonImmutable|null $reminded_at the hour-before reminder
 * @property-read PtaMeeting $meeting
 * @property-read Staff $staff
 * @property-read Student $student
 * @property-read Guardian|null $guardian
 */
class PtaBooking extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['pta_meeting_id', 'staff_id', 'starts_at', 'student_id', 'guardian_id', 'walk_in_name', 'topic'];

    /**
     * @return BelongsTo<PtaMeeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(PtaMeeting::class, 'pta_meeting_id');
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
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
        return $this->belongsTo(Guardian::class);
    }

    /**
     * Who is coming: the parent's name, or the walk-in's.
     */
    public function familyName(): string
    {
        return $this->guardian->name ?? (string) $this->walk_in_name;
    }

    protected function casts(): array
    {
        return ['attended_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime'];
    }
}
