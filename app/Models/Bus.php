<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A school bus (Sprint 16).
 *
 * @property int $id
 * @property string $name
 * @property string $registration e.g. "GR 2471-21"
 * @property int $seats for pupils
 * @property bool $active
 */
class Bus extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'registration', 'seats', 'active'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'active' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('transport')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
