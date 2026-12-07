<?php

namespace App\Livewire\Stores;

use App\Actions\Stores\SaveStoreItem;
use App\Enums\PermissionKey;
use App\Models\StoreCategory;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Money\Money;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Store items (Sprint 17, step 1): what the store keeps, by category, with each size's price,
 * stock, reorder level and value; adding and changing items with their sizes.
 */
#[Title('Store items')]
class Items extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: false)]
    public bool $lowOnly = false;

    /** The name of the item open in the form; null for a new one. */
    public ?string $group = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::StoresManage->value), 403);
    }

    /**
     * @return Collection<int, StoreCategory>
     */
    #[Computed]
    public function categories(): Collection
    {
        return StoreCategory::orderBy('name')->get()->toBase();
    }

    /**
     * Every item in the store (for the figures at the top), sizes in order.
     *
     * @return Collection<int, StoreItem>
     */
    #[Computed]
    public function all(): Collection
    {
        return StoreItem::with('category')->orderBy('name')->orderBy('sequence')->get()->toBase();
    }

    /**
     * The items shown, grouped by name (each group is one item with its sizes).
     *
     * @return Collection<string, Collection<int, StoreItem>>
     */
    #[Computed]
    public function groups(): Collection
    {
        $q = mb_strtolower(trim($this->search));

        return $this->all()
            ->filter(fn (StoreItem $i) => $this->category === '' || (string) $i->store_category_id === $this->category)
            ->filter(fn (StoreItem $i) => $q === '' || str_contains(mb_strtolower($i->name.' '.$i->size.' '.$i->category->name), $q))
            ->filter(fn (StoreItem $i) => ! $this->lowOnly || ($i->active && $i->isLow()))
            ->groupBy('name');
    }

    /**
     * @return array{items: int, value: string, low: int, out: int}
     */
    #[Computed]
    public function figures(): array
    {
        $active = $this->all()->where('active', true);

        return [
            'items' => $active->groupBy('name')->count(),
            'value' => Money::sum($active->map(fn (StoreItem $i) => $i->stockValue()))->format(),
            'low' => $active->filter(fn (StoreItem $i) => $i->on_hand > 0 && $i->isLow())->count(),
            'out' => $active->filter(fn (StoreItem $i) => $i->on_hand <= 0)->count(),
        ];
    }

    public function startItem(?string $name = null): void
    {
        $sizes = $name === null ? collect() : StoreItem::with('category')->where('name', $name)->orderBy('sequence')->get();
        abort_if($name !== null && $sizes->isEmpty(), 404);
        $first = $sizes->first();
        $this->resetErrorBag();
        $this->group = $name;
        $rows = $sizes->map(fn (StoreItem $i) => ['id' => $i->id, 'size' => $i->size, 'sell_price' => $i->sell_price?->plain() ?? '',
            'reorder_level' => (string) $i->reorder_level, 'active' => $i->active, 'on_hand' => $i->on_hand])->values()->all();
        $this->form = [
            'name' => $first->name ?? '', 'category' => $first?->category->name ?? '', 'unit' => $first->unit ?? 'piece',
            'sizes' => $rows === [] ? [$this->blankSize()] : $rows,
        ];
        Flux::modal('item')->show();
    }

    public function addSize(): void
    {
        $this->form['sizes'][] = $this->blankSize();
    }

    public function removeSize(int $i): void
    {
        unset($this->form['sizes'][$i]);
        $this->form['sizes'] = array_values($this->form['sizes']);
    }

    public function save(SaveStoreItem $save): void
    {
        try {
            $save->handle($this->user(), $this->form, $this->group);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('item')->close();
        Flux::toast(variant: 'success', text: __('Item saved.'));
        unset($this->all, $this->categories, $this->groups, $this->figures);
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'category', 'lowOnly');
    }

    /**
     * @return array{id: string, size: string, sell_price: string, reorder_level: string, active: bool, on_hand: int}
     */
    private function blankSize(): array
    {
        return ['id' => '', 'size' => '', 'sell_price' => '', 'reorder_level' => '', 'active' => true, 'on_hand' => 0];
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.stores.items');
    }
}
