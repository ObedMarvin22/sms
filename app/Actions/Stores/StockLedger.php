<?php

namespace App\Actions\Stores;

use App\Enums\PermissionKey;
use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Models\StoreItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The stock ledger (Sprint 17): the only way stock moves. Each movement locks the item's row, so
 * two people at the counter cannot sell the last shirt twice; stock never goes below zero; and the
 * item's on_hand always equals the sum of its movements.
 *
 * Average cost (choice B): stock coming in at a known cost moves the item's average cost
 * ((old stock × old average + new stock × its cost) ÷ all stock). Everything else moves at the
 * average cost of the moment, which is what an issue or a sale is valued at in reports.
 */
class StockLedger
{
    public function post(
        User $by,
        StoreItem $item,
        StockMovementType $type,
        int $quantity,
        ?int $unitCost = null,
        ?string $note = null,
        ?Model $source = null,
        ?CarbonInterface $on = null,
    ): StockMovement {
        self::authorize($by);
        if ($quantity === 0) {
            throw ValidationException::withMessages(['quantity' => 'Give a quantity.']);
        }
        if ($unitCost !== null && $unitCost < 0) {
            throw ValidationException::withMessages(['unit_cost' => 'A cost cannot be below zero.']);
        }

        return DB::transaction(function () use ($by, $item, $type, $quantity, $unitCost, $note, $source, $on): StockMovement {
            $locked = StoreItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $after = $locked->on_hand + $quantity;
            if ($after < 0) {
                throw ValidationException::withMessages(['quantity' => $locked->on_hand === 0
                    ? "There is no {$locked->label} in the store."
                    : "Only {$locked->on_hand} {$locked->label} left in the store."]);
            }

            $cost = $unitCost ?? $locked->average_cost;
            if ($quantity > 0 && $unitCost !== null) {
                $before = max(0, $locked->on_hand);
                $locked->average_cost = (int) round(($before * $locked->average_cost + $quantity * $unitCost) / ($before + $quantity));
            }
            $locked->on_hand = $after;
            $locked->save();

            $movement = StockMovement::create([
                'store_item_id' => $locked->id,
                'type' => $type,
                'quantity' => $quantity,
                'unit_cost' => $cost,
                'balance_after' => $after,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'note' => $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 200),
                'moved_on' => ($on ?? now())->toDateString(),
                'created_by' => $by->id,
            ]);

            $item->setRawAttributes($locked->getAttributes(), true);

            return $movement;
        });
    }

    public static function authorize(User $user): void
    {
        if (! $user->can(PermissionKey::StoresManage->value)) {
            throw new AuthorizationException('Only staff who run the store can move stock.');
        }
    }
}
