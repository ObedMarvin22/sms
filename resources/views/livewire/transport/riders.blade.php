@php $time = fn (?string $t) => $t === null ? '—' : substr($t, 0, 5); @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="transport-riders">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Bus riders') }}</flux:heading>
            <flux:text>{{ __('Who rides each route, where they get on and off, and how full the bus is on each trip.') }}</flux:text>
        </div>
        @if ($this->routes()->isNotEmpty())
            <flux:button variant="primary" icon="plus" wire:click="startRider">{{ __('Put a pupil on a bus') }}</flux:button>
        @endif
    </div>

    @if ($this->routes()->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.truck class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No routes yet') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('Add the routes and their stops first, then put pupils on them here.') }}</flux:text>
            <flux:button size="sm" :href="route('transport.routes')" wire:navigate>{{ __('Routes and buses') }}</flux:button>
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-[17rem_1fr]">
            <nav class="flex gap-2 overflow-x-auto lg:flex-col lg:overflow-visible" aria-label="{{ __('Routes') }}" data-test="route-list">
                @foreach ($this->routes() as $r)
                    @php $s = $this->seats($r); $full = $s['seats'] ? max($s['morning'], $s['afternoon']) / $s['seats'] : 0; @endphp
                    <button type="button" wire:click="selectRoute({{ $r->id }})" wire:key="pick-{{ $r->id }}" aria-current="{{ $r->id === $routeId ? 'true' : 'false' }}"
                        @class(['min-w-52 shrink-0 rounded-lg border px-3 py-2.5 text-start transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900 dark:focus-visible:outline-zinc-100',
                            'border-zinc-900 bg-zinc-50 dark:border-zinc-200 dark:bg-zinc-800/70' => $r->id === $routeId,
                            'border-zinc-200 bg-white hover:border-zinc-300 dark:border-zinc-700/80 dark:bg-zinc-900 dark:hover:border-zinc-600' => $r->id !== $routeId])>
                        <span class="flex items-center justify-between gap-2">
                            <span class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $r->name }}</span>
                            @unless ($r->active)<flux:badge size="sm">{{ __('Not running') }}</flux:badge>@endunless
                        </span>
                        <span class="mt-1 block text-xs text-zinc-500">{{ $r->bus?->name ?? __('No bus yet') }} · {{ trans_choice(':count rider|:count riders', max($s['morning'], $s['afternoon'])) }}@if ($s['seats']) / {{ $s['seats'] }}@endif</span>
                        @if ($s['seats'])
                            <span class="mt-2 block h-1 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700" aria-hidden="true">
                                <span @class(['block h-full rounded-full', 'bg-zinc-700 dark:bg-zinc-300' => $full < 0.9, 'bg-amber-500' => $full >= 0.9]) style="width: {{ min(100, round($full * 100)) }}%"></span>
                            </span>
                        @endif
                    </button>
                @endforeach
            </nav>

            @if ($route = $this->route())
                @php $s = $this->seats($route); $riders = $this->riders(); @endphp
                <section class="flex min-w-0 flex-col gap-4" data-test="route-riders">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <flux:heading size="lg">{{ $route->name }}</flux:heading>
                            <flux:text size="sm">{{ $route->bus ? $route->bus->name.' · '.$route->bus->registration : __('No bus yet, so no seat limit') }}</flux:text>
                        </div>
                        <flux:input size="sm" icon="magnifying-glass" wire:model.live.debounce.300ms="search" :placeholder="__('Find a pupil')" class="sm:max-w-60" :aria-label="__('Find a pupil on this route')" />
                    </div>

                    <dl class="grid grid-cols-2 gap-3" data-test="seats">
                        @foreach (['morning' => __('Morning trip'), 'afternoon' => __('Afternoon trip')] as $trip => $label)
                            <div class="rounded-lg border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-700/80 dark:bg-zinc-900">
                                <dt class="text-xs text-zinc-500">{{ $label }}</dt>
                                <dd class="mt-1 flex items-baseline gap-1.5">
                                    <span class="text-2xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">{{ $s[$trip] }}</span>
                                    <span class="text-sm text-zinc-500">{{ $s['seats'] ? __('of :n seats', ['n' => $s['seats']]) : __('riders') }}</span>
                                    @if ($s['seats'] && $s[$trip] >= $s['seats'])<flux:badge size="sm" color="amber" class="ms-auto">{{ __('Full') }}</flux:badge>@endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>

                    @if ($riders->isEmpty())
                        <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-700">
                            <flux:text>{{ trim($search) !== '' ? __('No pupil on this route matches ":q".', ['q' => $search]) : __('Nobody rides this route yet.') }}</flux:text>
                        </div>
                    @else
                        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900">
                            @foreach ($riders->groupBy('route_stop_id') as $stopId => $group)
                                @php $stop = $route->stops->firstWhere('id', $stopId); @endphp
                                <div class="flex items-center justify-between gap-3 border-b border-zinc-200 bg-zinc-50 px-4 py-2 dark:border-zinc-700/80 dark:bg-zinc-800/50" wire:key="stop-{{ $stopId }}">
                                    <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $stop?->name }}</span>
                                    <span class="text-xs tabular-nums text-zinc-500">{{ __('Pick-up :a · drop-off :b', ['a' => $time($stop?->morning_at), 'b' => $time($stop?->afternoon_at)]) }}</span>
                                </div>
                                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach ($group as $rider)
                                        <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5" wire:key="rider-{{ $rider->id }}">
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $rider->student->full_name }}</span>
                                                <span class="block text-xs text-zinc-500">{{ $rider->student->admission_number }} · {{ $rider->student->currentEnrolment?->stream?->full_name ?? '—' }}</span>
                                            </span>
                                            @if ($rider->trips !== \App\Enums\RiderTrips::Both)<flux:badge size="sm">{{ $rider->trips->label() }}</flux:badge>@endif
                                            @if ($rider->must_be_met)<flux:badge size="sm" color="sky" icon="hand-raised">{{ __('Must be met') }}</flux:badge>@endif
                                            <span class="flex">
                                                <flux:button size="xs" variant="ghost" wire:click="startRider({{ $rider->student_id }})">{{ __('Change') }}</flux:button>
                                                <flux:button size="xs" variant="ghost" wire:click="takeOff({{ $rider->student_id }})" wire:confirm="{{ __('Take :name off the bus from today? Their transport fee is unticked.', ['name' => $rider->student->full_name]) }}">{{ __('Take off') }}</flux:button>
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif
        </div>
    @endif

    <flux:modal name="rider" class="md:w-[32rem]">
        <form wire:submit="saveRider" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $this->currentRide() ? __('Change where they ride') : __('Put a pupil on a bus') }}</flux:heading>

            @if ($pupil = $this->student())
                <div class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                    <span>
                        <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $pupil->full_name }}</span>
                        <span class="block text-xs text-zinc-500">{{ $pupil->admission_number }} · {{ $pupil->currentEnrolment?->stream?->full_name ?? '—' }}</span>
                    </span>
                    <flux:button size="xs" variant="ghost" wire:click="$set('studentId', null)">{{ __('Change pupil') }}</flux:button>
                </div>
                @if ($ride = $this->currentRide())
                    <flux:text size="sm">{{ __('Rides :route from :stop now.', ['route' => $ride->route->name, 'stop' => $ride->stop->name]) }}</flux:text>
                @endif
            @else
                <div>
                    <flux:input wire:model.live.debounce.250ms="pupilSearch" icon="magnifying-glass" :label="__('Pupil')" :placeholder="__('Name or admission number')" autofocus />
                    <flux:error name="student" />
                    @if ($this->pupils()->isNotEmpty())
                        <ul class="mt-2 max-h-60 divide-y divide-zinc-100 overflow-y-auto rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700" data-test="pupil-results">
                            @foreach ($this->pupils() as $p)
                                <li wire:key="p-{{ $p->id }}">
                                    <button type="button" wire:click="choosePupil({{ $p->id }})" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-start hover:bg-zinc-50 focus-visible:bg-zinc-50 focus-visible:outline-none dark:hover:bg-zinc-800 dark:focus-visible:bg-zinc-800">
                                        <span class="text-sm text-zinc-900 dark:text-zinc-100">{{ $p->full_name }}</span>
                                        <span class="text-xs text-zinc-500">{{ $p->admission_number }} · {{ $p->currentEnrolment?->stream?->full_name ?? '—' }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($pupilSearch)) >= 2)
                        <flux:text size="sm" class="mt-2">{{ __('No pupil at the school matches that.') }}</flux:text>
                    @endif
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:select wire:model.live="form.bus_route_id" :label="__('Route')" :placeholder="__('Choose a route')">
                        @foreach ($this->routes()->where('active', true) as $r)<flux:select.option :value="$r->id">{{ $r->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="bus_route_id" />
                </div>
                <div>
                    <flux:select wire:model="form.route_stop_id" :label="__('Stop')" :placeholder="__('Choose the stop')">
                        @foreach ($this->routes()->firstWhere('id', (int) $form['bus_route_id'])?->stops ?? [] as $st)
                            <flux:select.option :value="$st->id">{{ $st->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="route_stop_id" />
                </div>
            </div>
            <flux:radio.group wire:model="form.trips" :label="__('Trips')" variant="segmented" size="sm">
                @foreach (\App\Enums\RiderTrips::cases() as $t)<flux:radio :value="$t->value" :label="$t->label()" />@endforeach
            </flux:radio.group>
            <flux:error name="trips" />
            <flux:field variant="inline">
                <flux:checkbox wire:model="form.must_be_met" />
                <flux:label>{{ __('Must be met at the stop') }}</flux:label>
                <flux:description>{{ __('Only handed to someone on their approved pickup list; otherwise they come back to school. Ticked for Creche to KG.') }}</flux:description>
            </flux:field>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="! $studentId">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
