<?php

namespace App\Livewire\Stores;

use App\Actions\Stores\ReceiveGoods;
use App\Enums\PermissionKey;
use App\Models\StoreDelivery;
use App\Models\StoreItem;
use App\Models\User;
use App\Support\Money\Money;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Goods received (Sprint 17, step 2): deliveries from suppliers, newest first, and recording a
 * new one with its lines.
 */
#[Title('Goods received')]
class Deliveries extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** @var array<string, mixed> */
    public array $form = [];

    public ?int $openId = null;

    public function mount(): void
    {
        abort_unless($this->user()->can(PermissionKey::StoresManage->value), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, StoreDelivery>
     */
    #[Computed]
    public function deliveries(): LengthAwarePaginator
    {
        $q = trim($this->search);

        return StoreDelivery::with('receiver')->withCount('lines')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('supplier', 'like', "%{$q}%")->orWhere('reference', 'like', "%{$q}%")))
            ->orderByDesc('received_on')->orderByDesc('id')->paginate(20);
    }

    /**
     * Items that can be received, for the line pickers.
     *
     * @return Collection<int, StoreItem>
     */
    #[Computed]
    public function items(): Collection
    {
        return StoreItem::with('category')->where('active', true)->orderBy('name')->orderBy('sequence')->get()->toBase();
    }

    #[Computed]
    public function open(): ?StoreDelivery
    {
        return $this->openId === null ? null : StoreDelivery::with(['lines.item', 'receiver'])->find($this->openId);
    }

    /**
     * The running total of the form, for display ("—" while a line is unfinished).
     */
    public function formTotal(): string
    {
        $sum = 0;
        foreach ($this->form['lines'] ?? [] as $l) {
            try {
                $sum += (int) ($l['quantity'] ?? 0) * Money::parse((string) ($l['unit_cost'] ?? ''))->pesewas;
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return Money::pesewas($sum)->format();
    }

    public function startDelivery(): void
    {
        $this->resetErrorBag();
        $this->form = ['supplier' => '', 'reference' => '', 'received_on' => today()->toDateString(), 'note' => '', 'lines' => [$this->blankLine(), $this->blankLine(), $this->blankLine()]];
        Flux::modal('delivery')->show();
    }

    public function addLine(): void
    {
        $this->form['lines'][] = $this->blankLine();
    }

    public function removeLine(int $i): void
    {
        unset($this->form['lines'][$i]);
        $this->form['lines'] = array_values($this->form['lines']);
    }

    /**
     * Picking an item fills the cost with its last average, as a starting point.
     */
    public function updatedForm(mixed $value, string $key): void
    {
        if (preg_match('/^lines\.(\d+)\.store_item_id$/', $key, $m) === 1 && ($this->form['lines'][$m[1]]['unit_cost'] ?? '') === '') {
            $item = StoreItem::find((int) $value);
            if ($item !== null && $item->average_cost > 0) {
                $this->form['lines'][$m[1]]['unit_cost'] = Money::pesewas($item->average_cost)->plain();
            }
        }
    }

    public function save(ReceiveGoods $receive): void
    {
        try {
            $delivery = $receive->handle($this->user(), $this->form);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('delivery')->close();
        Flux::toast(variant: 'success', text: __('Delivery from :supplier recorded. Stock is up to date.', ['supplier' => $delivery->supplier]));
        unset($this->deliveries);
    }

    public function show(int $id): void
    {
        $this->openId = $id;
        Flux::modal('lines')->show();
    }

    /**
     * @return array{store_item_id: string, quantity: string, unit_cost: string}
     */
    private function blankLine(): array
    {
        return ['store_item_id' => '', 'quantity' => '', 'unit_cost' => ''];
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.stores.deliveries');
    }
}
