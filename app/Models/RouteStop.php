<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/**
 * A stop on a bus route (Sprint 16), in order, with its morning and afternoon times ("06:45:00").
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

    /** @var list<string> */
    protected $fillable = ['bus_route_id', 'name', 'sequence', 'morning_at', 'afternoon_at'];

    protected function casts(): array
    {
        return ['sequence' => 'integer'];
    }
}
