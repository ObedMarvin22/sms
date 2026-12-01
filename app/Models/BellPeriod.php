<?php

namespace App\Models;

use App\Enums\PeriodKind;
use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of a bell schedule: "Period 3, 09:25–10:00" or "Short break". Lessons on the
 * timetable point at a lesson period, so its id stays the same when the schedule is edited.
 *
 * @property int $id
 * @property int $bell_schedule_id
 * @property int $sequence
 * @property PeriodKind $kind
 * @property string $label
 * @property string $starts_at "08:15:00"
 * @property string $ends_at
 * @property-read BellSchedule $schedule
 */
class BellPeriod extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['bell_schedule_id', 'sequence', 'kind', 'label', 'starts_at', 'ends_at'];

    /**
     * @return BelongsTo<BellSchedule, $this>
     */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BellSchedule::class, 'bell_schedule_id');
    }

    /**
     * "08:15–08:50".
     */
    public function times(): string
    {
        return substr($this->starts_at, 0, 5).'–'.substr($this->ends_at, 0, 5);
    }

    protected function casts(): array
    {
        return ['kind' => PeriodKind::class, 'sequence' => 'integer'];
    }
}
