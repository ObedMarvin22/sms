<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A stop on a bus route (Sprint 16), in order, with its morning and afternoon times ("06:45:00").
 * Changes are logged with the route's.
 *
 * @property int $id
 * @property int $bus_route_id
 * @property string $name
 * @property int $sequence
 * @property string|null $morning_at
 * @property string|null $afternoon_at
 */
class RouteStop extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['bus_route_id', 'name', 'sequence', 'morning_at', 'afternoon_at'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')->logOnly(['bus_route_id', 'name', 'sequence', 'morning_at', 'afternoon_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected function casts(): array
    {
        return ['sequence' => 'integer'];
    }
}
