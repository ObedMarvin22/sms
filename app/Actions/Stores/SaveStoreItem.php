<?php

namespace App\Actions\Stores;

use App\Models\StoreCategory;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Store items (Sprint 17, step 1). An item is saved with all its sizes at once (choice D): each
 * size is a row sharing the item's name, category and unit, with its own selling price and
 * reorder level. A size that has stock history cannot be removed, only marked "no longer stocked".
 * Stock itself is never typed in here: it comes through the stock ledger.
 */
class SaveStoreItem
{
    /**
     * @param  array{name?: string, category?: string, unit?: string, sizes?: list<array{id?: int|string|null, size?: string, sell_price?: string|null, reorder_level?: string|int|null, active?: bool}>}  $data
     * @param  string|null  $group  the name of the item being changed; null for a new item
     * @return Collection<int, StoreItem> the sizes, in order
     */
    public function handle(User $by, array $data, ?string $group = null): Collection
    {
        StockLedger::authorize($by);
        $name = trim((string) preg_replace('/\s+/', ' ', (string) ($data['name'] ?? '')));
        $categoryName = trim((string) preg_replace('/\s+/', ' ', (string) ($data['category'] ?? '')));
        $unit = mb_strtolower(trim((string) ($data['unit'] ?? ''))) ?: 'piece';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw ValidationException::withMessages(['name' => 'Give the item a name, e.g. "School shirt".']);
        }
        if (mb_strlen($categoryName) < 2 || mb_strlen($categoryName) > 40) {
            throw ValidationException::withMessages(['category' => 'Choose or type a category, e.g. Uniforms.']);
        }
        if (mb_strlen($unit) > 20) {
            throw ValidationException::withMessages(['unit' => 'Keep the unit short, e.g. piece, ream, pack.']);
        }

        $sizes = [];
        foreach ((array) ($data['sizes'] ?? []) as $row) {
            $size = trim((string) ($row['size'] ?? ''));
            $id = ($row['id'] ?? '') === '' || ($row['id'] ?? null) === null ? null : (int) $row['id'];
            $priceText = trim((string) ($row['sell_price'] ?? ''));
            $levelText = trim((string) ($row['reorder_level'] ?? ''));
            if ($id === null && $size === '' && $priceText === '' && $levelText === '') {
                continue; // an empty row on the form
            }
            if (mb_strlen($size) > 20) {
                throw ValidationException::withMessages(['sizes' => 'Keep sizes short, e.g. "Age 6" or "XL".']);
            }
            try {
                $price = $priceText === '' ? null : Money::parse($priceText);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['sizes' => 'Enter the price for "'.($size ?: $name).'" in cedis, e.g. 85.00.']);
            }
            if ($levelText !== '' && (preg_match('/^\d{1,6}$/', $levelText) !== 1)) {
                throw ValidationException::withMessages(['sizes' => 'Enter the reorder level for "'.($size ?: $name).'" as a whole number.']);
            }
            $sizes[] = ['id' => $id, 'size' => $size, 'sell_price' => $price, 'reorder_level' => (int) $levelText, 'active' => (bool) ($row['active'] ?? true)];
        }
        if ($sizes === []) {
            $sizes[] = ['id' => null, 'size' => '', 'sell_price' => null, 'reorder_level' => 0, 'active' => true];
        }
        $labels = array_map(fn ($s) => mb_strtolower($s['size']), $sizes);
        if (count($labels) !== count(array_unique($labels))) {
            throw ValidationException::withMessages(['sizes' => 'Each size can be listed once.']);
        }
        if (count($sizes) > 1 && in_array('', $labels, true)) {
            throw ValidationException::withMessages(['sizes' => 'Name every size, or keep a single row for an item without sizes.']);
        }

        return DB::transaction(function () use ($name, $categoryName, $unit, $sizes, $group): Collection {
            $existing = $group === null ? collect() : StoreItem::where('name', $group)->lockForUpdate()->get()->keyBy('id');
            if ($group !== null && $existing->isEmpty()) {
                throw ValidationException::withMessages(['name' => 'That item is no longer in the store.']);
            }
            $taken = StoreItem::where('name', $name)->whereNotIn('id', $existing->keys())->whereIn('size', array_column($sizes, 'size'))->first();
            if ($taken !== null) {
                throw ValidationException::withMessages(['name' => "There is already an item called {$taken->label}."]);
            }
            $category = StoreCategory::firstOrCreate(['name' => $categoryName]);

            $kept = array_filter(array_column($sizes, 'id'));
            foreach ($existing->except($kept) as $gone) {
                if ($gone->movements()->exists()) {
                    throw ValidationException::withMessages(['sizes' => "{$gone->label} has stock history. Untick \"Stocked\" instead of removing it."]);
                }
                $gone->delete();
            }

            $saved = collect();
            foreach ($sizes as $i => $s) {
                $item = $s['id'] === null ? new StoreItem : $existing->get($s['id']);
                if ($item === null) {
                    throw ValidationException::withMessages(['sizes' => 'One of the sizes is no longer in the store. Open the item again.']);
                }
                $item->fill([
                    'store_category_id' => $category->id, 'name' => $name, 'size' => $s['size'], 'unit' => $unit,
                    'sell_price' => $s['sell_price'], 'reorder_level' => $s['reorder_level'], 'sequence' => $i + 1, 'active' => $s['active'],
                ])->save();
                $saved->push($item);
            }

            return $saved;
        });
    }
}
