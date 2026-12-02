<?php

namespace App\Models;

use App\Enums\RiderTrips;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A pupil on a bus route from a date (Sprint 16): their stop, trips, and whether they must be met
 * at the stop. ends_on is set when they change or stop riding (history is kept). Logged.
 *
 * @property int $id
 * @property int $student_id
 * @property int $bus_route_id
 * @property int $route_stop_id
 * @property RiderTrips $trips
 * @property bool $must_be_met
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int|null $added_by
 * @property-read Student $student
 * @property-read BusRoute $route
 * @property-read RouteStop $stop
 */
class BusRider extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['student_id', 'bus_route_id', 'route_stop_id', 'trips', 'must_be_met', 'starts_on', 'ends_on', 'added_by'];

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<BusRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class, 'bus_route_id');
    }

    /**
     * @return BelongsTo<RouteStop, $this>
     */
    public function stop(): BelongsTo
    {
        return $this->belongsTo(RouteStop::class, 'route_stop_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('ends_on');
    }

    /**
     * Riders on a trip ('morning' or 'afternoon').
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnTrip(Builder $query, string $trip): void
    {
        $query->whereIn('trips', [RiderTrips::Both->value, $trip]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')
            ->logOnly(['student_id', 'bus_route_id', 'route_stop_id', 'trips', 'must_be_met', 'starts_on', 'ends_on'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return ['trips' => RiderTrips::class, 'must_be_met' => 'boolean', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }
}
