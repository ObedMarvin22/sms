<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A bus route (Sprint 16): its stops in order, its bus, driver and attendant, and the Transport
 * fee item its riders are charged.
 *
 * @property int $id
 * @property string $name
 * @property int|null $bus_id
 * @property int|null $driver_staff_id
 * @property int|null $attendant_staff_id
 * @property int|null $fee_item_id
 * @property bool $active
 * @property-read Bus|null $bus
 * @property-read Staff|null $driver
 * @property-read Staff|null $attendant
 * @property-read FeeItem|null $feeItem
 * @property-read Collection<int, RouteStop> $stops
 */
class BusRoute extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'bus_id', 'driver_staff_id', 'attendant_staff_id', 'fee_item_id', 'active'];

    /**
     * @return BelongsTo<Bus, $this>
     */
    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'driver_staff_id');
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function attendant(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'attendant_staff_id');
    }

    /**
     * @return BelongsTo<FeeItem, $this>
     */
    public function feeItem(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class);
    }

    /**
     * @return HasMany<RouteStop, $this>
     */
    public function stops(): HasMany
    {
        return $this->hasMany(RouteStop::class)->orderBy('sequence');
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
