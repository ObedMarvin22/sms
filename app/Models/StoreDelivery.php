<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Goods received from a supplier (Sprint 17, step 2). The lines are its stock movements.
 * Never changed or deleted: a mistake is put right with a stock adjustment.
 *
 * @property int $id
 * @property string $supplier
 * @property string|null $reference
 * @property CarbonImmutable $received_on
 * @property Money $total_cost
 * @property string|null $note
 * @property int|null $received_by
 * @property-read Collection<int, StockMovement> $lines
 * @property-read User|null $receiver
 */
class StoreDelivery extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['supplier', 'reference', 'received_on', 'total_cost', 'note', 'received_by'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A delivery is never changed. Adjust the stock instead.'));
        static::deleting(fn () => throw new LogicException('A delivery is never deleted. Adjust the stock instead.'));
    }

    protected function casts(): array
    {
        return ['received_on' => 'immutable_date', 'total_cost' => MoneyCast::class];
    }

    /**
     * @return MorphMany<StockMovement, $this>
     */
    public function lines(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'source');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('stores')->logFillable()->dontLogEmptyChanges();
    }
}
