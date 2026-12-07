<?php

namespace App\Actions\Stores;

use App\Enums\StockMovementType;
use App\Models\StoreDelivery;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Goods received (Sprint 17, step 2): a delivery from a supplier, with each item's quantity and
 * unit cost. Each line goes into the stock ledger as "received" at its cost, which moves the
 * item's average cost. The whole delivery is saved or none of it.
 */
class ReceiveGoods
{
    /**
     * @param  array{supplier?: string, reference?: string|null, received_on?: string, note?: string|null, lines?: list<array{store_item_id?: int|string|null, quantity?: int|string|null, unit_cost?: string|null}>}  $data
     */
    public function handle(User $by, array $data): StoreDelivery
    {
        StockLedger::authorize($by);
        $supplier = trim((string) preg_replace('/\s+/', ' ', (string) ($data['supplier'] ?? '')));
        $reference = trim((string) ($data['reference'] ?? ''));
        if (mb_strlen($supplier) < 2 || mb_strlen($supplier) > 80) {
            throw ValidationException::withMessages(['supplier' => 'Enter who delivered the goods.']);
        }
        if (mb_strlen($reference) > 40) {
            throw ValidationException::withMessages(['reference' => 'Keep the reference to 40 characters.']);
        }
        try {
            $on = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($data['received_on'] ?? '')) ?: throw new InvalidArgumentException;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['received_on' => 'Enter the day the goods came in.']);
        }
        if ($on->isAfter(today()) || $on->isBefore(today()->subYear())) {
            throw ValidationException::withMessages(['received_on' => 'The day must be today or in the past year.']);
        }

        $lines = [];
        foreach ((array) ($data['lines'] ?? []) as $row) {
            $itemId = ($row['store_item_id'] ?? '') === '' ? null : (int) $row['store_item_id'];
            $qtyText = trim((string) ($row['quantity'] ?? ''));
            $costText = trim((string) ($row['unit_cost'] ?? ''));
            if ($itemId === null && $qtyText === '' && $costText === '') {
                continue;
            }
            $item = $itemId === null ? null : StoreItem::where('active', true)->find($itemId);
            if ($item === null) {
                throw ValidationException::withMessages(['lines' => 'Choose an item for every line.']);
            }
            if (preg_match('/^\d{1,6}$/', $qtyText) !== 1 || (int) $qtyText < 1) {
                throw ValidationException::withMessages(['lines' => "Enter how many {$item->label} came in."]);
            }
            try {
                $cost = Money::parse($costText);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['lines' => "Enter what one {$item->label} cost, in cedis."]);
            }
            if (isset($lines[$item->id])) {
                throw ValidationException::withMessages(['lines' => "{$item->label} is on two lines. Put it on one."]);
            }
            $lines[$item->id] = ['item' => $item, 'quantity' => (int) $qtyText, 'unit_cost' => $cost->pesewas];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add the items that came in.']);
        }

        $note = trim((string) ($data['note'] ?? ''));

        return DB::transaction(function () use ($by, $supplier, $reference, $on, $note, $lines): StoreDelivery {
            $delivery = StoreDelivery::create([
                'supplier' => $supplier, 'reference' => $reference === '' ? null : $reference, 'received_on' => $on,
                'total_cost' => array_sum(array_map(fn ($l) => $l['quantity'] * $l['unit_cost'], $lines)),
                'note' => $note === '' ? null : mb_substr($note, 0, 200),
                'received_by' => $by->id,
            ]);
            $ledger = app(StockLedger::class);
            foreach ($lines as $l) {
                $ledger->post($by, $l['item'], StockMovementType::Received, $l['quantity'], $l['unit_cost'], null, $delivery, $on);
            }

            return $delivery;
        });
    }
}
