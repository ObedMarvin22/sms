<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A bed in a dormitory. Its current boarder is the allocation with no end date.
 *
 * @property int $id
 * @property int $dormitory_id
 * @property string $label e.g. "12" or "12A" (bunks)
 * @property-read Dormitory $dormitory
 * @property-read BedAllocation|null $currentAllocation
 */
class Bed extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['dormitory_id', 'label'];

    /**
     * @return BelongsTo<Dormitory, $this>
     */
    public function dormitory(): BelongsTo
    {
        return $this->belongsTo(Dormitory::class);
    }

    /**
     * @return HasOne<BedAllocation, $this>
     */
    public function currentAllocation(): HasOne
    {
        return $this->hasOne(BedAllocation::class)->whereNull('ends_on');
    }
}
