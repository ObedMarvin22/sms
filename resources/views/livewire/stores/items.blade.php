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
                                        <span class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ number_format($i->on_hand) }}</span>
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
</div>
