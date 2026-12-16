<div class="flex max-w-6xl flex-col gap-6" data-test="store-deliveries">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Goods received') }}</flux:heading>
            <flux:text>{{ __('Deliveries from suppliers. Recording one adds the items to stock at what they cost.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="startDelivery">{{ __('Record a delivery') }}</flux:button>
    </div>

    @if ($this->deliveries()->total() === 0 && $search === '')
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.inbox-arrow-down class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No deliveries yet') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('When goods come in, record the supplier, what came and what each one cost. For stock already on the shelves, use "Adjust stock" on Store items with the reason "Opening stock".') }}</flux:text>
            @if ($this->items()->isEmpty())
                <flux:button size="sm" :href="route('stores.items')" wire:navigate>{{ __('Add store items first') }}</flux:button>
            @endif
        </div>
    @else
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search supplier or reference')" class="max-w-xs" :aria-label="__('Search deliveries')" clearable />
        <flux:table :paginate="$this->deliveries()" data-test="deliveries">
            <flux:table.columns>
                <flux:table.column>{{ __('Received') }}</flux:table.column>
                <flux:table.column>{{ __('Supplier') }}</flux:table.column>
                <flux:table.column class="max-sm:hidden">{{ __('Reference') }}</flux:table.column>
                <flux:table.column align="end" class="max-sm:hidden">{{ __('Lines') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Cost') }}</flux:table.column>
                <flux:table.column class="max-md:hidden">{{ __('Recorded by') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($this->deliveries() as $d)
                    <flux:table.row :key="'d'.$d->id">
                        <flux:table.cell class="tabular-nums">{{ $d->received_on->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell class="font-medium text-zinc-900 dark:text-zinc-100">{{ $d->supplier }}</flux:table.cell>
                        <flux:table.cell class="max-sm:hidden">{{ $d->reference ?? '—' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums max-sm:hidden">{{ $d->lines_count }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $d->total_cost->format() }}</flux:table.cell>
                        <flux:table.cell class="max-md:hidden">{{ $d->receiver?->name ?? '—' }}</flux:table.cell>
                        <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="show({{ $d->id }})">{{ __('View') }}</flux:button></flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="7" class="py-8 text-center text-zinc-500">{{ __('No deliveries match.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="delivery" class="md:w-[44rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Record a delivery') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-[1fr_10rem_10rem]">
                <div><flux:input wire:model="form.supplier" :label="__('Supplier')" :placeholder="__('e.g. Kantamanto Uniforms Ltd')" maxlength="80" /><flux:error name="supplier" /></div>
                <div><flux:input wire:model="form.reference" :label="__('Invoice or waybill')" maxlength="40" /><flux:error name="reference" /></div>
                <div><flux:input type="date" wire:model="form.received_on" :label="__('Received on')" :max="today()->toDateString()" /><flux:error name="received_on" /></div>
            </div>
            <fieldset>
                <legend class="mb-2 text-sm font-medium">{{ __('What came in') }}</legend>
                <div class="mb-1 grid grid-cols-[1fr_5.5rem_7rem_2rem] gap-2 text-xs text-zinc-500 max-sm:hidden">
                    <span>{{ __('Item') }}</span><span>{{ __('Quantity') }}</span><span>{{ __('Cost each (GH₵)') }}</span><span></span>
                </div>
                <div class="flex flex-col gap-2">
                    @foreach ($form['lines'] ?? [] as $i => $l)
                        <div class="grid grid-cols-[1fr_5.5rem_7rem_2rem] items-center gap-2 max-sm:grid-cols-[1fr_1fr_2rem]" wire:key="line-{{ $i }}">
                            <flux:select wire:model.live="form.lines.{{ $i }}.store_item_id" :placeholder="__('Choose an item')" :aria-label="__('Item')" class="max-sm:col-span-3">
                                @foreach ($this->items() as $item)<flux:select.option :value="$item->id">{{ $item->label }}</flux:select.option>@endforeach
                            </flux:select>
                            <flux:input wire:model.live.debounce.400ms="form.lines.{{ $i }}.quantity" inputmode="numeric" placeholder="0" :aria-label="__('Quantity')" />
                            <flux:input wire:model.live.debounce.400ms="form.lines.{{ $i }}.unit_cost" inputmode="decimal" placeholder="0.00" :aria-label="__('Cost of one, in cedis')" />
                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeLine({{ $i }})" :aria-label="__('Remove this line')" />
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex items-center justify-between gap-3">
                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLine">{{ __('Add a line') }}</flux:button>
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Total') }} <span class="ms-1 font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="delivery-total">{{ $this->formTotal() }}</span></p>
                </div>
                <flux:error name="lines" />
            </fieldset>
            <div><flux:input wire:model="form.note" :label="__('Note')" :placeholder="__('Optional')" maxlength="200" /></div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Add to stock') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="lines" class="md:w-[36rem]">
        @if ($d = $this->open())
            <div class="flex flex-col gap-4" data-test="delivery-lines">
                <div>
                    <flux:heading size="lg">{{ $d->supplier }}</flux:heading>
                    <flux:text>{{ $d->received_on->format('l j F Y') }}@if ($d->reference) · {{ $d->reference }}@endif · {{ __('recorded by :name', ['name' => $d->receiver?->name ?? '—']) }}</flux:text>
                </div>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Item') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Quantity') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Each') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Cost') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($d->lines as $line)
                            <flux:table.row :key="'l'.$line->id">
                                <flux:table.cell>{{ $line->item->label }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ number_format($line->quantity) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ \App\Support\Money\Money::pesewas($line->unit_cost)->format() }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ \App\Support\Money\Money::pesewas($line->unit_cost * $line->quantity)->format() }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                        <flux:table.row>
                            <flux:table.cell colspan="3" class="font-medium">{{ __('Total') }}</flux:table.cell>
                            <flux:table.cell align="end" class="font-semibold tabular-nums">{{ $d->total_cost->format() }}</flux:table.cell>
                        </flux:table.row>
                    </flux:table.rows>
                </flux:table>
                @if ($d->note)<flux:text size="sm">{{ $d->note }}</flux:text>@endif
            </div>
        @endif
    </flux:modal>
</div>
