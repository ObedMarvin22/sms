<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One lesson on a timetable: a subject for a stream in a lesson period on a weekday (1 Monday
 * to 5 Friday). Its teacher is the stream's teacher for the subject that year (TimetableRules).
 *
 * @property int $id
 * @property int $timetable_id
 * @property int $stream_id
 * @property int $bell_period_id
 * @property int $weekday
 * @property int $subject_id
 * @property string|null $venue
 * @property-read Timetable $timetable
 * @property-read Stream $stream
 * @property-read BellPeriod $period
 * @property-read Subject $subject
 */
class TimetableLesson extends Model
{
    use BelongsToSchool;

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];

    /** @var list<string> */
    protected $fillable = ['timetable_id', 'stream_id', 'bell_period_id', 'weekday', 'subject_id', 'venue'];

    /**
     * @return BelongsTo<Timetable, $this>
     */
    public function timetable(): BelongsTo
    {
        return $this->belongsTo(Timetable::class);
    }

    /**
     * @return BelongsTo<Stream, $this>
     */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    /**
     * @return BelongsTo<BellPeriod, $this>
     */
    public function period(): BelongsTo
    {
        return $this->belongsTo(BellPeriod::class, 'bell_period_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
