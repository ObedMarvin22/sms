<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A school day's plan: lesson periods, breaks and assembly with times, Monday to Friday
 * (timetable step 1). Classes follow one; a class with none follows the default.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_default
 * @property CarbonImmutable $updated_at
 * @property-read Collection<int, BellPeriod> $periods in order
 * @property-read Collection<int, SchoolClass> $classes
 */
class BellSchedule extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'is_default'];

    /**
     * @return HasMany<BellPeriod, $this>
     */
    public function periods(): HasMany
    {
        return $this->hasMany(BellPeriod::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<SchoolClass, $this>
     */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('timetable')->logOnly(['name', 'is_default'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
