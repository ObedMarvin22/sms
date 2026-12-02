<?php

namespace App\Models;

use App\Enums\PickupCollector;
use App\Enums\TripStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A rider's mark on a trip (Sprint 16): on the bus, not here, dropped off (with the named
 * collector for a pupil who must be met) or back to school. Every change is logged.
 *
 * @property int $id
 * @property int $bus_trip_id
 * @property int $student_id
 * @property int|null $route_stop_id
 * @property TripStatus $status
 * @property bool $must_be_met
 * @property PickupCollector|null $collector_kind
 * @property int|null $guardian_id
 * @property int|null $pickup_person_id
 * @property int|null $one_time_pickup_id
 * @property string|null $collector_name
 * @property string|null $note
 * @property CarbonImmutable $marked_at
 * @property int|null $marked_by
 * @property-read BusTrip $trip
 * @property-read Student $student
 * @property-read RouteStop|null $stop
 */
class BusTripMark extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['bus_trip_id', 'student_id', 'route_stop_id', 'status', 'must_be_met', 'collector_kind', 'guardian_id', 'pickup_person_id',
        'one_time_pickup_id', 'collector_name', 'note', 'marked_at', 'marked_by'];

    /**
     * @return BelongsTo<BusTrip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(BusTrip::class, 'bus_trip_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<RouteStop, $this>
     */
    public function stop(): BelongsTo
    {
        return $this->belongsTo(RouteStop::class, 'route_stop_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')
            ->logOnly(['bus_trip_id', 'student_id', 'status', 'collector_kind', 'collector_name', 'note', 'marked_by'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return ['status' => TripStatus::class, 'collector_kind' => PickupCollector::class, 'must_be_met' => 'boolean', 'marked_at' => 'immutable_datetime'];
    }
}
