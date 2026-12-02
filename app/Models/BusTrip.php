<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A route's morning or afternoon trip on a day (Sprint 16), with a mark per rider.
 *
 * @property int $id
 * @property int $bus_route_id
 * @property CarbonImmutable $date
 * @property string $trip morning | afternoon
 * @property CarbonImmutable $started_at
 * @property int|null $started_by
 * @property CarbonImmutable|null $finished_at
 * @property int|null $finished_by
 * @property-read BusRoute $route
 * @property-read Collection<int, BusTripMark> $marks
 */
class BusTrip extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['bus_route_id', 'date', 'trip', 'started_at', 'started_by', 'finished_at', 'finished_by'];

    /**
     * @return BelongsTo<BusRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(BusRoute::class, 'bus_route_id');
    }

    /**
     * @return HasMany<BusTripMark, $this>
     */
    public function marks(): HasMany
    {
        return $this->hasMany(BusTripMark::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')->logOnly(['bus_route_id', 'date', 'trip', 'started_at', 'finished_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }
}
