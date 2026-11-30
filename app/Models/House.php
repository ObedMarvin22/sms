<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A boarding house (SPEC section 12), with its house masters or mistresses and dormitories.
 *
 * @property int $id
 * @property string $name
 * @property string|null $gender "boys", "girls" or null for mixed
 * @property-read Collection<int, Dormitory> $dormitories
 * @property-read Collection<int, Staff> $masters
 */
class House extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name', 'gender'];

    /**
     * @return HasMany<Dormitory, $this>
     */
    public function dormitories(): HasMany
    {
        return $this->hasMany(Dormitory::class)->orderBy('name');
    }

    /**
     * Through the school-owned HouseMaster pivot, so links get school_id.
     *
     * @return BelongsToMany<Staff, $this, HouseMaster>
     */
    public function masters(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'house_masters')->using(HouseMaster::class)->withTimestamps();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('boarding')->logOnly(['name', 'gender'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
