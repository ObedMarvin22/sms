<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Stores\AdjustStock;
use App\Actions\Stores\ReceiveGoods;
use App\Enums\RoleKey;
use App\Enums\StockMovementType;
use App\Livewire\Stores\Deliveries;
use App\Livewire\Stores\Items;
use App\Models\StockMovement;
use App\Models\StoreDelivery;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 17 (inventory and stores) step 2: goods received and stock adjustments.
*/

beforeEach(function () {
    $this->school = setUpStoresSchool();
    [$this->six, $this->eight] = storeItem('School shirt', [['size' => 'Age 6', 'sell_price' => '85'], ['size' => 'Age 8', 'sell_price' => '90']])->all();
    $this->book = storeItem('Exercise book', [['size' => '', 'sell_price' => '4.50']], 'Books')->sole();
    $this->receive = app(ReceiveGoods::class);
    $this->adjust = app(AdjustStock::class);
});

function delivery(array $data = []): StoreDelivery
{
    return test()->receive->handle(test()->storekeeper, [
        'supplier' => 'Kantamanto Uniforms', 'reference' => 'INV-2207', 'received_on' => today()->toDateString(),
        'lines' => [
            ['store_item_id' => (string) test()->six->id, 'quantity' => '20', 'unit_cost' => '55'],
            ['store_item_id' => (string) test()->book->id, 'quantity' => '200', 'unit_cost' => '2.80'],
            ['store_item_id' => '', 'quantity' => '', 'unit_cost' => ''],
        ], ...$data,
    ]);
}

it('records a delivery: each line goes into stock at its cost, with the total', function () {
    $d = delivery();

    expect($d->total_cost->pesewas)->toBe(20 * 5500 + 200 * 280)
        ->and($d->lines()->count())->toBe(2)
        ->and($this->six->fresh()->on_hand)->toBe(20)
        ->and($this->six->fresh()->average_cost)->toBe(5500)
        ->and($this->book->fresh()->on_hand)->toBe(200)
        ->and(StockMovement::where('source_type', StoreDelivery::class)->pluck('type')->unique()->all())->toBe([StockMovementType::Received])
        ->and(Activity::where(['log_name' => 'stores', 'subject_type' => StoreDelivery::class])->count())->toBe(1);
});

it('moves the average cost with each delivery', function () {
    delivery();
    delivery(['lines' => [['store_item_id' => (string) $this->six->id, 'quantity' => '10', 'unit_cost' => '61']]]);

    expect($this->six->fresh()->average_cost)->toBe(5700) // (20 × 55 + 10 × 61) ÷ 30
        ->and($this->six->fresh()->on_hand)->toBe(30);
});

it('saves the whole delivery or none of it', function () {
    expect(fn () => delivery(['lines' => [
        ['store_item_id' => (string) $this->six->id, 'quantity' => '5', 'unit_cost' => '55'],
        ['store_item_id' => (string) $this->eight->id, 'quantity' => '5', 'unit_cost' => 'free'],
    ]]))->toThrow(ValidationException::class, 'cost, in cedis');

    expect(StoreDelivery::count())->toBe(0)->and(StockMovement::count())->toBe(0);
});

it('refuses a delivery without a supplier, lines, a valid day, or with an item twice', function () {
    $line = ['store_item_id' => (string) $this->six->id, 'quantity' => '5', 'unit_cost' => '55'];

    expect(fn () => delivery(['supplier' => '']))->toThrow(ValidationException::class, 'who delivered')
        ->and(fn () => delivery(['lines' => []]))->toThrow(ValidationException::class, 'Add the items')
        ->and(fn () => delivery(['received_on' => today()->addDay()->toDateString()]))->toThrow(ValidationException::class, 'today or in the past year')
        ->and(fn () => delivery(['received_on' => 'yesterday']))->toThrow(ValidationException::class, 'the day the goods came in')
        ->and(fn () => delivery(['lines' => [$line, $line]]))->toThrow(ValidationException::class, 'on two lines')
        ->and(fn () => delivery(['lines' => [[...$line, 'quantity' => '0']]]))->toThrow(ValidationException::class, 'how many')
        ->and(fn () => delivery(['lines' => [[...$line, 'store_item_id' => '']]]))->toThrow(ValidationException::class, 'Choose an item');
});

it('never changes or deletes a delivery', function () {
    $d = delivery();

    expect(fn () => $d->update(['supplier' => 'Someone else']))->toThrow(LogicException::class)
        ->and(fn () => $d->delete())->toThrow(LogicException::class);
});

it('adjusts stock in and out with a reason, and never below zero', function () {
    $opening = $this->adjust->handle($this->storekeeper, $this->eight, ['direction' => 'in', 'reason' => 'opening', 'quantity' => '12', 'unit_cost' => '50']);
    $torn = $this->adjust->handle($this->storekeeper, $this->eight, ['direction' => 'out', 'reason' => 'damaged', 'quantity' => '2', 'note' => 'Torn sleeves']);

    expect($opening->quantity)->toBe(12)->and($opening->note)->toBe('Opening stock')
        ->and($torn->quantity)->toBe(-2)->and($torn->note)->toBe('Damaged: Torn sleeves')->and($torn->unit_cost)->toBe(5000)
        ->and($this->eight->fresh()->on_hand)->toBe(10)
        ->and(fn () => $this->adjust->handle($this->storekeeper, $this->eight, ['direction' => 'out', 'reason' => 'lost', 'quantity' => '11']))->toThrow(ValidationException::class, 'Only 10')
        ->and(fn () => $this->adjust->handle($this->storekeeper, $this->eight, ['direction' => 'out', 'reason' => 'opening', 'quantity' => '1']))->toThrow(ValidationException::class, 'reason')
        ->and(fn () => $this->adjust->handle($this->storekeeper, $this->eight, ['direction' => 'out', 'reason' => 'other', 'quantity' => '1']))->toThrow(ValidationException::class, 'Say what happened')
        ->and(fn () => $this->adjust->handle($this->storekeeper, $this->eight, ['direction' => 'in', 'reason' => 'found', 'quantity' => '1.5']))->toThrow(ValidationException::class, 'whole number');
});

it('is for staff who run the store', function () {
    $teacher = User::factory()->for($this->school)->create();
    $teacher->assignRole(RoleKey::ClassTeacher->value);

    expect(fn () => $this->receive->handle($teacher, []))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->adjust->handle($teacher, $this->six, []))->toThrow(AuthorizationException::class);

    $this->actingAs($teacher)->get('http://greenhill.localhost/stores/deliveries')->assertForbidden();
    $this->actingAs($this->storekeeper)->get('http://greenhill.localhost/stores/deliveries')->assertOk()->assertSee('No deliveries yet');
});

it('records a delivery on screen and shows its lines', function () {
    Livewire::actingAs($this->storekeeper)->test(Deliveries::class)
        ->call('startDelivery')->set('form.supplier', 'Kantamanto Uniforms')
        ->set('form.lines.0.store_item_id', (string) $this->six->id)->set('form.lines.0.quantity', '20')->set('form.lines.0.unit_cost', '55')
        ->set('form.lines.1.store_item_id', (string) $this->book->id)->set('form.lines.1.quantity', '10')->set('form.lines.1.unit_cost', '3')
        ->assertSee('GH₵1,130.00')
        ->call('save')->assertHasNoErrors()
        ->assertSee('Kantamanto Uniforms')->assertSee('GH₵1,130.00')
        ->call('show', StoreDelivery::sole()->id)->assertSee('School shirt (Age 6)');

    expect($this->six->fresh()->on_hand)->toBe(20);
});

it('fills a line\'s cost with the average cost when an item is picked', function () {
    delivery();

    Livewire::actingAs($this->storekeeper)->test(Deliveries::class)
        ->call('startDelivery')->set('form.lines.0.store_item_id', (string) $this->six->id)
        ->assertSet('form.lines.0.unit_cost', '55.00');
});

it('shows the stock card and adjusts stock from it', function () {
    delivery();

    Livewire::actingAs($this->storekeeper)->test(Items::class)
        ->call('openCard', $this->six->id)->assertSee('From Kantamanto Uniforms')->assertSee('+20')
        ->call('startAdjust', 'out')->set('adjust.reason', 'lost')->set('adjust.quantity', '3')->call('saveAdjustment')->assertHasNoErrors()
        ->assertSee('Lost or stolen')->assertSee('−3')->assertSee('17 piece in stock');

    expect($this->six->fresh()->on_hand)->toBe(17);
});
