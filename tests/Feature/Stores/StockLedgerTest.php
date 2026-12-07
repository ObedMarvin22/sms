<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Stores\StockLedger;
use App\Enums\StockMovementType as T;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 17 (inventory and stores) step 1: the stock ledger.
*/

beforeEach(function () {
    $this->school = setUpStoresSchool();
    $this->ledger = app(StockLedger::class);
    $this->item = storeItem()->first();
});

it('keeps the quantity equal to the sum of the movements', function () {
    $this->ledger->post($this->storekeeper, $this->item, T::Received, 40, 6000);
    $this->ledger->post($this->storekeeper, $this->item, T::Sold, -3);
    $this->ledger->post($this->storekeeper, $this->item, T::Returned, 1);
    $this->ledger->post($this->storekeeper, $this->item, T::Adjusted, -2, note: 'Torn in the store');

    $item = $this->item->fresh();
    expect($item->on_hand)->toBe(36)
        ->and((int) StockMovement::where('store_item_id', $item->id)->sum('quantity'))->toBe(36)
        ->and(StockMovement::where('store_item_id', $item->id)->orderByDesc('id')->value('balance_after'))->toBe(36)
        ->and($this->item->on_hand)->toBe(36); // the passed model is refreshed too
});

it('never lets stock go below zero', function () {
    expect(fn () => $this->ledger->post($this->storekeeper, $this->item, T::Sold, -1))->toThrow(ValidationException::class, 'There is no School shirt (Age 6)');

    $this->ledger->post($this->storekeeper, $this->item, T::Received, 2, 6000);

    expect(fn () => $this->ledger->post($this->storekeeper, $this->item, T::Issued, -3))->toThrow(ValidationException::class, 'Only 2 School shirt (Age 6) left')
        ->and($this->item->fresh()->on_hand)->toBe(2)
        ->and(StockMovement::count())->toBe(1);
});

it('checks the stock on the row it locks, not the copy it was given', function () {
    $this->ledger->post($this->storekeeper, $this->item, T::Received, 1, 6000);
    $stale = $this->item->fresh();
    $this->ledger->post($this->storekeeper, $this->item, T::Sold, -1);

    expect(fn () => $this->ledger->post($this->storekeeper, $stale, T::Sold, -1))->toThrow(ValidationException::class, 'There is no');
});

it('moves the average cost only when stock comes in at a cost', function () {
    $this->ledger->post($this->storekeeper, $this->item, T::Received, 10, 5000); // 10 at 50.00
    $this->ledger->post($this->storekeeper, $this->item, T::Received, 30, 6000); // 30 at 60.00 → 57.50
    expect($this->item->fresh()->average_cost)->toBe(5750);

    $sale = $this->ledger->post($this->storekeeper, $this->item, T::Sold, -4);
    $found = $this->ledger->post($this->storekeeper, $this->item, T::Adjusted, 1, note: 'Found in the back');

    expect($sale->unit_cost)->toBe(5750)
        ->and($found->unit_cost)->toBe(5750)
        ->and($this->item->fresh()->average_cost)->toBe(5750)
        ->and($this->item->fresh()->stockValue()->pesewas)->toBe(37 * 5750);
});

it('never changes or deletes a movement', function () {
    $m = $this->ledger->post($this->storekeeper, $this->item, T::Received, 5, 6000);

    expect(fn () => $m->update(['quantity' => 50]))->toThrow(LogicException::class, 'never changed')
        ->and(fn () => $m->delete())->toThrow(LogicException::class, 'never deleted')
        ->and($m->fresh()->quantity)->toBe(5);
});

it('refuses a zero quantity and a negative cost', function () {
    expect(fn () => $this->ledger->post($this->storekeeper, $this->item, T::Received, 0))->toThrow(ValidationException::class, 'quantity')
        ->and(fn () => $this->ledger->post($this->storekeeper, $this->item, T::Received, 1, -5))->toThrow(ValidationException::class, 'below zero');
});

it('is for staff who run the store, and every movement is logged', function () {
    $teacher = User::factory()->for($this->school)->create();
    $teacher->assignRole('class_teacher');

    expect(fn () => $this->ledger->post($teacher, $this->item, T::Received, 5, 100))->toThrow(AuthorizationException::class);

    $m = $this->ledger->post($this->storekeeper, $this->item, T::Received, 5, 100);

    expect(Activity::where(['log_name' => 'stores', 'subject_type' => StockMovement::class, 'subject_id' => $m->id])->exists())->toBeTrue()
        ->and($m->created_by)->toBe($this->storekeeper->id)
        ->and($m->moved_on->isToday())->toBeTrue();
});
