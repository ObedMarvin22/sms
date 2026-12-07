<?php

use App\Actions\Stores\SaveStoreItem;
use App\Enums\RoleKey;
use App\Models\School;
use App\Models\StoreItem;
use App\Models\User;
use Illuminate\Support\Collection;

require_once __DIR__.'/../Chat/helpers.php';

/*
| Shared set-up for the stores tests (Sprint 17): a school with a storekeeper.
*/

function setUpStoresSchool(): School
{
    $school = setUpChatSchool();
    test()->onSchool($school);
    test()->storekeeper = User::factory()->for($school)->create();
    test()->storekeeper->assignRole(RoleKey::Storekeeper->value);

    return $school;
}

/**
 * @param  list<array{size?: string, sell_price?: string, reorder_level?: string}>  $sizes
 * @return Collection<int, StoreItem>
 */
function storeItem(string $name = 'School shirt', array $sizes = [['size' => 'Age 6', 'sell_price' => '85', 'reorder_level' => '10']], string $category = 'Uniforms'): Collection
{
    return app(SaveStoreItem::class)->handle(test()->storekeeper, ['name' => $name, 'category' => $category, 'unit' => 'piece', 'sizes' => $sizes]);
}
