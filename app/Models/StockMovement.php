<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One line of the stock ledger (Sprint 17). Append-only, like the fee ledger: saving changes to a
 * movement or deleting one throws; a mistake is put right with another movement. Written only by
 * StockLedger::post().
 *
 * @property int $id
 * @property int $store_item_id
 * @property StockMovementType $type
 * @property int $quantity + in, - out
 * @property int $unit_cost pesewas per unit at the time
 * @property int $balance_after
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $note
 * @property CarbonImmutable $moved_on
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property-read StoreItem $item
 */
class StockMovement extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['store_item_id', 'type', 'quantity', 'unit_cost', 'balance_after', 'source_type', 'source_id', 'note', 'moved_on', 'created_by'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements are never changed. Add another movement instead.'));
        static::deleting(fn () => throw new LogicException('Stock movements are never deleted. Add another movement instead.'));
    }

    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'quantity' => 'integer', 'unit_cost' => 'integer', 'balance_after' => 'integer', 'moved_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<StoreItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StoreItem::class, 'store_item_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->dontLogEmptyChanges();
    }
}
