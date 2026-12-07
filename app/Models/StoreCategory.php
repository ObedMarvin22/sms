<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A group of store items, e.g. Uniforms, Books, Stationery (Sprint 17).
 *
 * @property int $id
 * @property string $name
 */
class StoreCategory extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['name'];

    /**
     * @return HasMany<StoreItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(StoreItem::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
