<?php

namespace App\Models;

use App\Enums\RiderTrips;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A parent saying a child will not take the bus on a day (Sprint 16): one or both trips. Logged.
 *
 * @property int $id
 * @property int $student_id
 * @property CarbonImmutable $date
 * @property RiderTrips $trips
 * @property string|null $note
 * @property int|null $guardian_id
 * @property-read Student $student
 * @property-read Guardian|null $guardian
 */
class BusAbsence extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['student_id', 'date', 'trips', 'note', 'guardian_id'];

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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')->logOnly(['student_id', 'date', 'trips', 'note', 'guardian_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'trips' => RiderTrips::class];
    }
}
