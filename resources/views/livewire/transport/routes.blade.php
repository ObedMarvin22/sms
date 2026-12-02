@php $time = fn (?string $t) => $t === null ? '—' : substr($t, 0, 5); @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="transport-routes">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Routes and buses') }}</flux:heading>
            <flux:text>{{ __('Each route\'s stops in the order the bus reaches them in the morning, with pick-up and drop-off times.') }}</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button icon="plus" wire:click="startBus">{{ __('Add a bus') }}</flux:button>
            <flux:button variant="primary" icon="plus" wire:click="startRoute">{{ __('Add a route') }}</flux:button>
        </div>
    </div>

    @if ($this->routes()->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.truck class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No routes yet') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('Add your buses first, then each route with its stops. Pupils are put on a route in the next step.') }}</flux:text>
        </div>
    @else
        <div class="grid gap-4 lg:grid-cols-2" data-test="routes">
            @foreach ($this->routes() as $r)
                <section @class(['rounded-xl border bg-white p-5 dark:bg-zinc-900', 'border-zinc-200 dark:border-zinc-700/80' => $r->active, 'border-dashed border-zinc-300 opacity-70 dark:border-zinc-700' => ! $r->active]) wire:key="route-{{ $r->id }}">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <flux:heading>{{ $r->name }}@unless ($r->active)<flux:badge size="sm" class="ms-2">{{ __('Not running') }}</flux:badge>@endunless</flux:heading>
                            <flux:text size="sm">
                                {{ $r->bus ? $r->bus->name.' · '.$r->bus->registration : __('No bus yet') }}
                                · {{ trans_choice(':count rider|:count riders', $this->riders($r)) }}@if ($r->bus) {{ __('of :n seats', ['n' => $r->bus->seats]) }}@endif
                            </flux:text>
                        </div>
                        <flux:button size="sm" variant="ghost" wire:click="startRoute({{ $r->id }})">{{ __('Edit') }}</flux:button>
                    </div>
                    <dl class="mt-3 grid grid-cols-3 gap-3 text-sm">
                        <div><dt class="text-xs text-zinc-500">{{ __('Driver') }}</dt><dd class="text-zinc-900 dark:text-zinc-100">{{ $r->driver?->full_name ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-zinc-500">{{ __('Attendant') }}</dt><dd class="text-zinc-900 dark:text-zinc-100">{{ $r->attendant?->full_name ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-zinc-500">{{ __('Fee') }}</dt><dd class="text-zinc-900 dark:text-zinc-100">{{ $r->feeItem?->name ?? __('None') }}</dd></div>
                    </dl>
                    <ol class="mt-4 border-s-2 border-zinc-200 ps-4 dark:border-zinc-700">
                        @foreach ($r->stops as $s)
                            <li class="relative flex items-center justify-between gap-3 py-1 text-sm">
                                <span class="absolute -start-[1.4rem] top-2.5 size-2.5 rounded-full border-2 border-white bg-zinc-400 dark:border-zinc-900"></span>
                                <span class="text-zinc-800 dark:text-zinc-200">{{ $s->name }}</span>
                                <span class="tabular-nums text-xs text-zinc-500">{{ $time($s->morning_at) }} · {{ $time($s->afternoon_at) }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="mt-1 text-xs text-zinc-500">{{ __('Times: morning pick-up · afternoon drop-off') }}</p>
                </section>
            @endforeach
        </div>
    @endif

    <section data-test="buses">
        <flux:heading class="mb-2">{{ __('Buses') }}</flux:heading>
        @if ($this->buses()->isEmpty())
            <flux:text>{{ __('No buses yet.') }}</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Bus') }}</flux:table.column>
                    <flux:table.column>{{ __('Number plate') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Seats') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->buses() as $b)
                        <flux:table.row :key="'b'.$b->id">
                            <flux:table.cell class="font-medium">{{ $b->name }}@unless ($b->active)<flux:badge size="sm" class="ms-2">{{ __('Off the road') }}</flux:badge>@endunless</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $b->registration }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $b->seats }}</flux:table.cell>
                            <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="startBus({{ $b->id }})">{{ __('Edit') }}</flux:button></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </section>

    <flux:modal name="bus" class="md:w-[26rem]">
        <form wire:submit="saveBus" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $busId ? __('Change bus') : __('Add a bus') }}</flux:heading>
            <div><flux:input wire:model="bus.name" :label="__('Name')" :placeholder="__('e.g. Bus 1')" maxlength="40" /><flux:error name="name" /></div>
            <div><flux:input wire:model="bus.registration" :label="__('Number plate')" placeholder="GR 2471-21" /><flux:error name="registration" /></div>
            <div><flux:input type="number" min="1" max="120" wire:model="bus.seats" :label="__('Seats for pupils')" /><flux:error name="seats" /></div>
            @if ($busId)<flux:checkbox wire:model="bus.active" :label="__('On the road')" />@endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="route" class="md:w-[40rem]">
        <form wire:submit="saveRoute" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $routeId ? __('Change route') : __('Add a route') }}</flux:heading>
            <div><flux:input wire:model="route.name" :label="__('Name')" :placeholder="__('e.g. Adenta – East Legon')" maxlength="60" /><flux:error name="name" /></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:select wire:model="route.bus_id" :label="__('Bus')" :placeholder="__('None yet')">
                        @foreach ($this->buses() as $b)<flux:select.option :value="$b->id">{{ $b->name }} · {{ $b->registration }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="bus_id" />
                </div>
                <div>
                    <flux:select wire:model="route.fee_item_id" :label="__('Transport fee')" :placeholder="__('No fee')">
                        @foreach ($this->feeItems() as $f)<flux:select.option :value="$f->id">{{ $f->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="fee_item_id" />
                </div>
                <div>
                    <flux:select wire:model="route.driver_staff_id" :label="__('Driver')" :placeholder="__('None yet')">
                        @foreach ($this->staff() as $s)<flux:select.option :value="$s->id">{{ $s->full_name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="driver_staff_id" />
                </div>
                <div>
                    <flux:select wire:model="route.attendant_staff_id" :label="__('Attendant')" :placeholder="__('None yet')">
                        @foreach ($this->staff() as $s)<flux:select.option :value="$s->id">{{ $s->full_name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="attendant_staff_id" />
                </div>
            </div>
            @if ($this->feeItems()->isEmpty())
                <flux:text size="sm">{{ __('To charge for this route, add an optional fee item in the Transport category under Fees → Fee items.') }}</flux:text>
            @endif
            <fieldset>
                <legend class="mb-2 text-sm font-medium">{{ __('Stops, in morning order') }}</legend>
                <div class="mb-1 grid grid-cols-[1fr_6rem_6rem_4rem] gap-2 text-xs text-zinc-500"><span>{{ __('Stop') }}</span><span>{{ __('Pick-up') }}</span><span>{{ __('Drop-off') }}</span><span></span></div>
                <div class="flex flex-col gap-2">
                    @foreach ($route['stops'] ?? [] as $i => $s)
                        <div class="grid grid-cols-[1fr_6rem_6rem_4rem] items-center gap-2" wire:key="stop-{{ $i }}">
                            <flux:input wire:model="route.stops.{{ $i }}.name" :placeholder="__('e.g. Adenta Barrier')" :aria-label="__('Stop name')" />
                            <flux:input type="time" wire:model="route.stops.{{ $i }}.morning_at" :aria-label="__('Morning pick-up')" />
                            <flux:input type="time" wire:model="route.stops.{{ $i }}.afternoon_at" :aria-label="__('Afternoon drop-off')" />
                            <div class="flex">
                                <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="moveStop({{ $i }}, -1)" :aria-label="__('Move up')" />
                                <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="moveStop({{ $i }}, 1)" :aria-label="__('Move down')" />
                            </div>
                        </div>
                    @endforeach
                </div>
                <flux:button size="sm" variant="ghost" icon="plus" class="mt-2" wire:click="addStop">{{ __('Add a stop') }}</flux:button>
                <flux:error name="stops" />
            </fieldset>
            @if ($routeId)<flux:checkbox wire:model="route.active" :label="__('Running')" />@endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
