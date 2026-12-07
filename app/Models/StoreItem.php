<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One thing the store keeps, in one size (Sprint 17). Sizes of the same item share its name and
 * category (choice D). `on_hand` and `average_cost` are changed only by StockLedger, never filled.
 *
 * @property int $id
 * @property int $store_category_id
 * @property string $name e.g. "School shirt"
 * @property string $size '' when the item has no sizes
 * @property string $unit e.g. "piece", "ream", "pack"
 * @property Money|null $sell_price null when not sold to pupils
 * @property int $reorder_level
 * @property int $on_hand
 * @property int $average_cost pesewas per unit
 * @property int $sequence
 * @property bool $active
 * @property-read string $label "School shirt (Age 6)"
 * @property-read StoreCategory $category
 */
class StoreItem extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['store_category_id', 'name', 'size', 'unit', 'sell_price', 'reorder_level', 'sequence', 'active'];

    /** @var array<string, mixed> */
    protected $attributes = ['size' => '', 'unit' => 'piece', 'reorder_level' => 0, 'on_hand' => 0, 'average_cost' => 0, 'sequence' => 0, 'active' => true];

    protected function casts(): array
    {
        return ['sell_price' => MoneyCast::class, 'reorder_level' => 'integer', 'on_hand' => 'integer', 'average_cost' => 'integer', 'sequence' => 'integer', 'active' => 'boolean'];
    }

    /**
     * @return BelongsTo<StoreCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(StoreCategory::class, 'store_category_id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getLabelAttribute(): string
    {
        return $this->size === '' ? $this->name : "{$this->name} ({$this->size})";
    }

    /**
     * At or below its reorder level (and the level is set), or none left.
     */
    public function isLow(): bool
    {
        return $this->on_hand <= 0 || ($this->reorder_level > 0 && $this->on_hand <= $this->reorder_level);
    }

    /**
     * What the stock on the shelf cost, at average cost.
     */
    public function stockValue(): Money
    {
        return Money::pesewas(max(0, $this->on_hand) * $this->average_cost);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
