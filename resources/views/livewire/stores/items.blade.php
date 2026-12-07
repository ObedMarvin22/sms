@php $f = $this->figures(); @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="store-items">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Store items') }}</flux:heading>
            <flux:text>{{ __('What the store keeps, with each size\'s selling price, stock and the level at which to reorder.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="startItem">{{ __('Add an item') }}</flux:button>
    </div>

    @if ($this->all()->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.archive-box class="size-8 text-zinc-400" />
            <flux:heading>{{ __('The store is empty') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('Add the things the store keeps: uniforms with their sizes, books, stationery, cleaning materials. Stock is added when goods are received.') }}</flux:text>
            <flux:button size="sm" variant="primary" icon="plus" wire:click="startItem">{{ __('Add an item') }}</flux:button>
        </div>
    @else
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="store-figures">
            <x-analytics.kpi icon="archive-box" :label="__('Items stocked')" :value="number_format($f['items'])" :sub="trans_choice(':count category|:count categories', $this->categories()->count())" />
            <x-analytics.kpi icon="banknotes" :label="__('Stock value')" :value="$f['value']" :sub="__('at average cost')" />
            <x-analytics.kpi icon="arrow-trending-down" :label="__('Low on stock')" :value="number_format($f['low'])" :sub="__('at or below the reorder level')" />
            <x-analytics.kpi icon="exclamation-triangle" :label="__('Out of stock')" :value="number_format($f['out'])" :sub="__('sizes with none left')" />
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search items')" class="max-w-xs" :aria-label="__('Search items')" clearable />
            <flux:select wire:model.live="category" class="max-w-52" :aria-label="__('Category')">
                <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
                @foreach ($this->categories() as $c)<flux:select.option :value="$c->id">{{ $c->name }}</flux:select.option>@endforeach
            </flux:select>
            <flux:switch wire:model.live="lowOnly" :label="__('Low or out of stock only')" />
        </div>

        @if ($this->groups()->isEmpty())
            <div class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-700">
                <flux:heading>{{ __('No items match') }}</flux:heading>
                <flux:button size="sm" variant="ghost" wire:click="clearFilters">{{ __('Clear the filters') }}</flux:button>
            </div>
        @else
            <flux:table data-test="items">
                <flux:table.columns>
                    <flux:table.column>{{ __('Item') }}</flux:table.column>
                    <flux:table.column>{{ __('Size') }}</flux:table.column>
                    <flux:table.column align="end" class="max-sm:hidden">{{ __('Price') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('In stock') }}</flux:table.column>
                    <flux:table.column align="end" class="max-md:hidden">{{ __('Reorder at') }}</flux:table.column>
                    <flux:table.column align="end" class="max-md:hidden">{{ __('Value') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->groups() as $name => $sizes)
                        @foreach ($sizes as $i)
                            <flux:table.row :key="'i'.$i->id" @class(['opacity-60' => ! $i->active, 'border-t-zinc-300 dark:border-t-zinc-600' => $loop->first])>
                                <flux:table.cell>
                                    @if ($loop->first)
                                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $name }}</span>
                                        <span class="block text-xs text-zinc-500">{{ $i->category->name }} · {{ __('per :unit', ['unit' => $i->unit]) }}</span>
                                    @endif
                                </flux:table.cell>
                                <flux:table.cell>{{ $i->size === '' ? '—' : $i->size }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums max-sm:hidden">{{ $i->sell_price?->format() ?? __('Not sold') }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    <span class="inline-flex items-center gap-2">
                                        @if (! $i->active)
                                            <flux:badge size="sm">{{ __('Not stocked') }}</flux:badge>
                                        @elseif ($i->on_hand <= 0)
                                            <flux:badge size="sm" color="red">{{ __('Out') }}</flux:badge>
                                        @elseif ($i->isLow())
                                            <flux:badge size="sm" color="amber">{{ __('Low') }}</flux:badge>
                                        @endif
                                        <button type="button" wire:click="openCard({{ $i->id }})" class="rounded font-medium tabular-nums text-zinc-900 underline decoration-zinc-300 underline-offset-4 hover:decoration-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 dark:text-zinc-100 dark:decoration-zinc-600 dark:hover:decoration-zinc-300 dark:focus-visible:outline-zinc-100" aria-label="{{ __('Stock card for :item', ['item' => $i->label]) }}">{{ number_format($i->on_hand) }}</button>
                                    </span>
                                </flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums max-md:hidden">{{ $i->reorder_level ?: '—' }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums max-md:hidden">{{ $i->stockValue()->format() }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    @if ($loop->first)
                                        <flux:button size="sm" variant="ghost" wire:click="startItem(@js($name))">{{ __('Edit') }}</flux:button>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    @endif

    <flux:modal name="item" class="md:w-[40rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $group ? __('Change item') : __('Add an item') }}</flux:heading>
            <div><flux:input wire:model="form.name" :label="__('Name')" :placeholder="__('e.g. School shirt')" maxlength="60" /><flux:error name="name" /></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:input wire:model="form.category" :label="__('Category')" list="store-categories" :placeholder="__('e.g. Uniforms')" maxlength="40" />
                    <datalist id="store-categories">
                        @foreach ($this->categories() as $c)<option value="{{ $c->name }}"></option>@endforeach
                        @foreach (['Uniforms', 'Books', 'Stationery', 'Cleaning', 'Kitchen', 'Sports'] as $suggest)<option value="{{ $suggest }}"></option>@endforeach
                    </datalist>
                    <flux:error name="category" />
                </div>
                <div><flux:input wire:model="form.unit" :label="__('Counted in')" :placeholder="__('piece, ream, pack')" maxlength="20" /><flux:error name="unit" /></div>
            </div>
            <fieldset>
                <legend class="mb-1 text-sm font-medium">{{ __('Sizes') }}</legend>
                <flux:text size="sm" class="mb-2">{{ __('Leave the size empty for an item without sizes. Leave the price empty if it is not sold to pupils.') }}</flux:text>
                <div class="mb-1 grid grid-cols-[1fr_7rem_6rem_5rem_2rem] gap-2 text-xs text-zinc-500 max-sm:hidden">
                    <span>{{ __('Size') }}</span><span>{{ __('Price (GH₵)') }}</span><span>{{ __('Reorder at') }}</span><span>{{ __('Stocked') }}</span><span></span>
                </div>
                <div class="flex flex-col gap-2">
                    @foreach ($form['sizes'] ?? [] as $i => $s)
                        <div class="grid grid-cols-[1fr_7rem_6rem_5rem_2rem] items-center gap-2 max-sm:grid-cols-2" wire:key="size-{{ $i }}-{{ $s['id'] ?: 'new' }}">
                            <flux:input wire:model="form.sizes.{{ $i }}.size" :placeholder="__('e.g. Age 6')" :aria-label="__('Size')" maxlength="20" />
                            <flux:input wire:model="form.sizes.{{ $i }}.sell_price" inputmode="decimal" placeholder="0.00" :aria-label="__('Selling price in cedis')" />
                            <flux:input wire:model="form.sizes.{{ $i }}.reorder_level" inputmode="numeric" placeholder="0" :aria-label="__('Reorder level')" />
                            <flux:checkbox wire:model="form.sizes.{{ $i }}.active" :aria-label="__('Stocked')" />
                            @if (($s['id'] ?? '') === '' || ($s['on_hand'] ?? 0) === 0)
                                <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeSize({{ $i }})" :aria-label="__('Remove this size')" />
                            @else
                                <span></span>
                            @endif
                        </div>
                    @endforeach
                </div>
                <flux:button size="sm" variant="ghost" icon="plus" class="mt-2" wire:click="addSize">{{ __('Add a size') }}</flux:button>
                <flux:error name="sizes" />
            </fieldset>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="card" class="md:w-[44rem]">
        @if ($card = $this->card())
            <div class="flex flex-col gap-5" data-test="stock-card">
                <div class="flex flex-wrap items-start justify-between gap-3 pe-8">
                    <div>
                        <flux:heading size="lg">{{ $card->label }}</flux:heading>
                        <flux:text>{{ $card->category->name }} · {{ __(':count :unit in stock', ['count' => number_format($card->on_hand), 'unit' => $card->unit]) }} · {{ __('average cost :cost', ['cost' => \App\Support\Money\Money::pesewas($card->average_cost)->format()]) }}</flux:text>
                    </div>
                    @unless ($adjust['open'] ?? false)
                        <div class="flex gap-2">
                            <flux:button size="sm" icon="plus" wire:click="startAdjust('in')">{{ __('Add stock') }}</flux:button>
                            <flux:button size="sm" icon="minus" wire:click="startAdjust('out')" :disabled="$card->on_hand <= 0">{{ __('Take out') }}</flux:button>
                        </div>
                    @endunless
                </div>

                @if ($adjust['open'] ?? false)
                    @php $reasons = ($adjust['direction'] ?? '') === 'in' ? \App\Actions\Stores\AdjustStock::REASONS_IN : \App\Actions\Stores\AdjustStock::REASONS_OUT; @endphp
                    <form wire:submit="saveAdjustment" class="flex flex-col gap-4 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50" data-test="adjust-form">
                        <flux:heading>{{ ($adjust['direction'] ?? '') === 'in' ? __('Add stock') : __('Take stock out') }}</flux:heading>
                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <flux:select wire:model="adjust.reason" :label="__('Reason')" :placeholder="__('Choose')">
                                    @foreach ($reasons as $key => $label)<flux:select.option :value="$key">{{ $label }}</flux:select.option>@endforeach
                                </flux:select>
                                <flux:error name="reason" />
                            </div>
                            <div><flux:input wire:model="adjust.quantity" inputmode="numeric" :label="__('How many')" /><flux:error name="quantity" /></div>
                            @if (($adjust['direction'] ?? '') === 'in')
                                <div><flux:input wire:model="adjust.unit_cost" inputmode="decimal" :label="__('Cost each (GH₵)')" :placeholder="__('Average cost')" /><flux:error name="unit_cost" /></div>
                            @endif
                        </div>
                        <div><flux:input wire:model="adjust.note" :label="__('Note')" :placeholder="__('What happened')" maxlength="150" /><flux:error name="note" /></div>
                        <flux:text size="sm">{{ __('Deliveries from suppliers go under Goods received. An adjustment cannot be undone, only balanced by another one.') }}</flux:text>
                        <div class="flex justify-end gap-2">
                            <flux:button variant="ghost" wire:click="$set('adjust.open', false)">{{ __('Cancel') }}</flux:button>
                            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                        </div>
                    </form>
                @endif

                @if ($this->movements()->isEmpty())
                    <flux:text>{{ __('No stock has moved yet. Record a delivery under Goods received, or add opening stock here.') }}</flux:text>
                @else
                    <flux:table data-test="movements">
                        <flux:table.columns>
                            <flux:table.column>{{ __('Date') }}</flux:table.column>
                            <flux:table.column>{{ __('What') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('In / out') }}</flux:table.column>
                            <flux:table.column align="end">{{ __('Balance') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->movements() as $m)
                                <flux:table.row :key="'m'.$m->id">
                                    <flux:table.cell class="whitespace-nowrap tabular-nums">{{ $m->moved_on->format('j M Y') }}</flux:table.cell>
                                    <flux:table.cell>
                                        <span class="block text-zinc-900 dark:text-zinc-100">{{ $m->type->label() }}</span>
                                        <span class="block text-xs text-zinc-500">{{ collect([$this->describe($m), $m->author?->name])->filter()->implode(' · ') }}</span>
                                    </flux:table.cell>
                                    <flux:table.cell align="end" @class(['tabular-nums font-medium', 'text-green-700 dark:text-green-400' => $m->quantity > 0, 'text-zinc-900 dark:text-zinc-100' => $m->quantity < 0])>{{ $m->quantity > 0 ? '+' : '−' }}{{ number_format(abs($m->quantity)) }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ number_format($m->balance_after) }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
