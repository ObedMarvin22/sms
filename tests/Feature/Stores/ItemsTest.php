<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Stores\SaveStoreItem;
use App\Actions\Stores\StockLedger;
use App\Enums\PermissionKey;
use App\Enums\RoleKey;
use App\Enums\StockMovementType;
use App\Livewire\Stores\Items;
use App\Models\StoreCategory;
use App\Models\StoreItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/*
| Sprint 17 (inventory and stores) step 1: items, sizes, prices and reorder levels.
*/

beforeEach(function () {
    $this->school = setUpStoresSchool();
    $this->save = app(SaveStoreItem::class);
});

it('saves an item with its sizes in order, each with its price and reorder level', function () {
    $sizes = storeItem('School shirt', [
        ['size' => 'Age 6', 'sell_price' => '85', 'reorder_level' => '10'],
        ['size' => 'Age 8', 'sell_price' => '90.50', 'reorder_level' => ''],
        ['size' => '', 'sell_price' => '', 'reorder_level' => ''], // an empty form row
    ]);

    expect($sizes->pluck('label')->all())->toBe(['School shirt (Age 6)', 'School shirt (Age 8)'])
        ->and($sizes[1]->sell_price->pesewas)->toBe(9050)
        ->and($sizes[1]->reorder_level)->toBe(0)
        ->and($sizes[0]->on_hand)->toBe(0)
        ->and(StoreCategory::pluck('name')->all())->toBe(['Uniforms'])
        ->and(Activity::where(['log_name' => 'stores', 'subject_type' => StoreItem::class])->count())->toBe(2);
});

it('saves an item without sizes, and one that is not sold to pupils', function () {
    $mop = storeItem('Mop head', [], 'Cleaning')->sole();

    expect($mop->size)->toBe('')
        ->and($mop->label)->toBe('Mop head')
        ->and($mop->sell_price)->toBeNull();
});

it('changes an item and its sizes together, keeping the same rows', function () {
    [$six] = storeItem('School shirt', [['size' => 'Age 6', 'sell_price' => '85'], ['size' => 'Age 8', 'sell_price' => '90']])->all();

    $this->save->handle($this->storekeeper, ['name' => 'School shirt (white)', 'category' => 'Uniforms', 'unit' => 'piece', 'sizes' => [
        ['id' => $six->id, 'size' => 'Age 6', 'sell_price' => '88', 'reorder_level' => '12'],
        ['size' => 'Age 10', 'sell_price' => '95'],
    ]], 'School shirt');

    expect(StoreItem::orderBy('sequence')->pluck('size')->all())->toBe(['Age 6', 'Age 10'])
        ->and($six->fresh()->name)->toBe('School shirt (white)')
        ->and($six->fresh()->sell_price->pesewas)->toBe(8800);
});

it('keeps a size with stock history: it can only be marked not stocked', function () {
    [$six, $eight] = storeItem('School shirt', [['size' => 'Age 6'], ['size' => 'Age 8']])->all();
    app(StockLedger::class)->post($this->storekeeper, $eight, StockMovementType::Received, 5, 6000);

    expect(fn () => $this->save->handle($this->storekeeper, ['name' => 'School shirt', 'category' => 'Uniforms', 'sizes' => [['id' => $six->id, 'size' => 'Age 6']]], 'School shirt'))
        ->toThrow(ValidationException::class, 'has stock history');

    $this->save->handle($this->storekeeper, ['name' => 'School shirt', 'category' => 'Uniforms', 'sizes' => [
        ['id' => $six->id, 'size' => 'Age 6'], ['id' => $eight->id, 'size' => 'Age 8', 'active' => false],
    ]], 'School shirt');

    expect($eight->fresh()->active)->toBeFalse()->and($eight->fresh()->on_hand)->toBe(5);
});

it('refuses a missing name or category, a bad price, a size twice, a blank size among sizes, and a name in use', function () {
    storeItem();
    $try = fn (array $data) => fn () => $this->save->handle($this->storekeeper, ['name' => 'Exercise book', 'category' => 'Books', 'sizes' => [], ...$data]);

    expect($try(['name' => 'x']))->toThrow(ValidationException::class, 'Give the item a name')
        ->and($try(['category' => '']))->toThrow(ValidationException::class, 'category')
        ->and($try(['sizes' => [['size' => 'A4', 'sell_price' => 'ten']]]))->toThrow(ValidationException::class, 'in cedis')
        ->and($try(['sizes' => [['size' => 'A4', 'reorder_level' => '-3']]]))->toThrow(ValidationException::class, 'whole number')
        ->and($try(['sizes' => [['size' => 'A4'], ['size' => 'a4']]]))->toThrow(ValidationException::class, 'listed once')
        ->and($try(['sizes' => [['size' => 'A4'], ['size' => '', 'sell_price' => '5']]]))->toThrow(ValidationException::class, 'Name every size')
        ->and($try(['name' => 'School shirt', 'sizes' => [['size' => 'Age 6']]]))->toThrow(ValidationException::class, 'already an item called School shirt (Age 6)');
});

it('is for staff who run the store', function () {
    $teacher = User::factory()->for($this->school)->create();
    $teacher->assignRole(RoleKey::ClassTeacher->value);

    expect(fn () => $this->save->handle($teacher, ['name' => 'Chalk', 'category' => 'Stationery']))->toThrow(AuthorizationException::class);

    $this->actingAs($teacher)->get('http://greenhill.localhost/stores/items')->assertForbidden();
    $this->actingAs($this->storekeeper)->get('http://greenhill.localhost/stores/items')->assertOk()->assertSee('Store items');
});

it('gives every school a Storekeeper role, and staff the right to ask the store', function () {
    $keeper = Role::findByName(RoleKey::Storekeeper->value);

    expect($keeper->hasPermissionTo(PermissionKey::StoresManage->value))->toBeTrue()
        ->and($keeper->hasPermissionTo(PermissionKey::StoresApprove->value))->toBeFalse()
        ->and(Role::findByName(RoleKey::ClassTeacher->value)->hasPermissionTo(PermissionKey::StoresRequest->value))->toBeTrue()
        ->and(Role::findByName(RoleKey::Headteacher->value)->hasPermissionTo(PermissionKey::StoresApprove->value))->toBeTrue()
        ->and(Role::findByName(RoleKey::Bursar->value)->hasPermissionTo(PermissionKey::StoresManage->value))->toBeTrue();
});

it('lists items with their stock, filters them, and adds an item on screen', function () {
    [$six] = storeItem('School shirt', [['size' => 'Age 6', 'sell_price' => '85', 'reorder_level' => '10'], ['size' => 'Age 8', 'sell_price' => '90']])->all();
    storeItem('Exercise book', [['size' => '', 'sell_price' => '4.50', 'reorder_level' => '100']], 'Books');
    app(StockLedger::class)->post($this->storekeeper, $six, StockMovementType::Received, 8, 6000);

    Livewire::actingAs($this->storekeeper)->test(Items::class)
        ->assertSee('School shirt')->assertSee('Age 8')->assertSee('GH₵85.00')->assertSee('GH₵480.00') // 8 × 60.00
        ->assertSee('Low')->assertSee('Out')
        ->set('search', 'book')->assertSee('Exercise book')->assertDontSee('Age 8')
        ->set('search', '')->set('lowOnly', true)->assertSee('Age 6')
        ->set('lowOnly', false)
        ->call('startItem')->set('form.name', 'Chalk')->set('form.category', 'Stationery')->set('form.unit', 'box')
        ->set('form.sizes.0.sell_price', '')->call('save')->assertHasNoErrors()
        ->assertSee('Chalk')->assertSee('per box');

    expect(StoreItem::where('name', 'Chalk')->sole()->category->name)->toBe('Stationery');
});
