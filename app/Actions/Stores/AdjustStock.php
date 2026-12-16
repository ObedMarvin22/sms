<?php

namespace App\Actions\Stores;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Stock adjustments (Sprint 17, step 2): opening stock, items found, damaged, lost or expired,
 * and putting right a mistake. Always with a reason; "Other" needs a note. Stock coming in may
 * carry a unit cost (opening stock usually does); without one it comes in at the average cost.
 */
class AdjustStock
{
    public const REASONS_IN = ['opening' => 'Opening stock', 'found' => 'Found', 'other' => 'Other'];

    public const REASONS_OUT = ['damaged' => 'Damaged', 'lost' => 'Lost or stolen', 'expired' => 'Expired', 'other' => 'Other'];

    /**
     * @param  array{direction?: string, quantity?: int|string|null, reason?: string, note?: string|null, unit_cost?: string|null}  $data
     */
    public function handle(User $by, StoreItem $item, array $data): StockMovement
    {
        StockLedger::authorize($by);
        $in = ($data['direction'] ?? '') === 'in';
        if (! in_array($data['direction'] ?? '', ['in', 'out'], true)) {
            throw ValidationException::withMessages(['direction' => 'Choose whether stock is added or taken away.']);
        }
        $reasons = $in ? self::REASONS_IN : self::REASONS_OUT;
        $reason = (string) ($data['reason'] ?? '');
        if (! isset($reasons[$reason])) {
            throw ValidationException::withMessages(['reason' => 'Choose a reason.']);
        }
        $qtyText = trim((string) ($data['quantity'] ?? ''));
        if (preg_match('/^\d{1,6}$/', $qtyText) !== 1 || (int) $qtyText < 1) {
            throw ValidationException::withMessages(['quantity' => 'Enter how many, as a whole number.']);
        }
        $note = trim((string) ($data['note'] ?? ''));
        if ($reason === 'other' && mb_strlen($note) < 3) {
            throw ValidationException::withMessages(['note' => 'Say what happened.']);
        }
        $cost = null;
        $costText = trim((string) ($data['unit_cost'] ?? ''));
        if ($in && $costText !== '') {
            try {
                $cost = Money::parse($costText)->pesewas;
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['unit_cost' => 'Enter the cost of one, in cedis.']);
            }
        }

        $text = $reasons[$reason].($note === '' ? '' : ": {$note}");

        return app(StockLedger::class)->post($by, $item, StockMovementType::Adjusted, $in ? (int) $qtyText : -(int) $qtyText, $cost, $text);
    }
}
