<?php

namespace App\Models;

use App\Enums\AbsenceReason;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A parent's notice that a child will be away, for one day or a few (Parent app 2). The
 * register shows the child as excused on those days. Cancelled, never deleted.
 *
 * @property int $id
 * @property int $student_id
 * @property int $guardian_id Who reported it.
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property AbsenceReason $reason
 * @property string|null $note
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read Guardian $guardian
 */
class AbsenceReport extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['student_id', 'guardian_id', 'starts_on', 'ends_on', 'reason', 'note'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Absence reports are cancelled, never deleted.'));
    }

    /**
     * Reports still standing that cover the day.
     *
     * @param  Builder<AbsenceReport>  $query
     */
    public function scopeCovering(Builder $query, CarbonImmutable $day): void
    {
        $query->whereNull('cancelled_at')
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day);
    }

    /**
     * What the register shows, e.g. "Reported by parent: Sick (fever since last night)".
     */
    public function registerNote(): string
    {
        return mb_substr('Reported by parent: '.$this->reason->label().($this->note !== null ? " ({$this->note})" : ''), 0, 255);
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

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'reason' => AbsenceReason::class,
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('attendance')
            ->logOnly(['student_id', 'guardian_id', 'starts_on', 'ends_on', 'reason', 'note', 'cancelled_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
