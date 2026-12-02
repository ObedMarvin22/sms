@php
    use App\Enums\TripStatus;
    $time = fn (?string $t) => $t === null ? '' : substr($t, 0, 5);
    $photo = fn (string $kind, int $id) => route('transport.photo', ['kind' => $kind, 'id' => $id]);
    $trip = $this->busTrip();
    $sheet = $this->sheet();
    $counts = $sheet->countBy(fn ($row) => $row['mark']?->status->value ?? 'unmarked');
@endphp
<div class="mx-auto flex w-full max-w-xl flex-col gap-5" data-test="my-bus">
    @if ($this->routes()->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.truck class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No bus for you yet') }}</flux:heading>
            <flux:text class="max-w-sm">{{ __('Ask the office to name you as the driver or attendant of a route under Routes and buses.') }}</flux:text>
        </div>
    @else
        <div>
            <flux:heading size="xl">{{ $this->route()?->name }}</flux:heading>
            <flux:text>{{ now()->format('l j F') }}@if ($this->route()?->bus) · {{ $this->route()->bus->name }} · {{ $this->route()->bus->registration }}@endif</flux:text>
        </div>

        <div class="flex flex-col gap-2">
            @if ($this->routes()->count() > 1)
                <flux:select wire:change="choose($event.target.value, '{{ $this->trip }}')" :aria-label="__('Route')">
                    @foreach ($this->routes() as $r)<option value="{{ $r->id }}" @selected($r->id === $routeId)>{{ $r->name }}</option>@endforeach
                </flux:select>
            @endif
            <div class="grid grid-cols-2 gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="{{ __('Trip') }}">
                @foreach (['morning' => __('Morning'), 'afternoon' => __('Afternoon')] as $key => $label)
                    <button type="button" role="tab" aria-selected="{{ $this->trip === $key ? 'true' : 'false' }}" wire:click="choose({{ $routeId }}, '{{ $key }}')"
                        @class(['rounded-md py-2.5 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-zinc-900 dark:focus-visible:outline-zinc-100',
                            'bg-white text-zinc-900 shadow-sm dark:bg-zinc-700 dark:text-white' => $this->trip === $key,
                            'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $this->trip !== $key])>{{ $label }}</button>
                @endforeach
            </div>
        </div>

        @if ($trip === null)
            <div class="flex flex-col items-center gap-4 rounded-xl border border-zinc-200 bg-white px-6 py-10 text-center dark:border-zinc-700/80 dark:bg-zinc-900">
                <flux:text>{{ trans_choice(':count pupil rides this trip.|:count pupils ride this trip.', \App\Actions\Transport\TransportRules::tripRiders($this->route(), $this->trip)) }}</flux:text>
                <flux:button variant="primary" icon="play" wire:click="start" class="w-full sm:w-auto">{{ $this->trip === 'morning' ? __('Start the morning trip') : __('Start the afternoon trip') }}</flux:button>
            </div>
        @else
            <dl class="grid grid-cols-3 gap-2 text-center" data-test="trip-counts">
                <div class="rounded-lg border border-zinc-200 bg-white py-2 dark:border-zinc-700/80 dark:bg-zinc-900"><dt class="text-xs text-zinc-500">{{ __('On the bus') }}</dt><dd class="text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">{{ $counts->get('on', 0) }}</dd></div>
                <div class="rounded-lg border border-zinc-200 bg-white py-2 dark:border-zinc-700/80 dark:bg-zinc-900"><dt class="text-xs text-zinc-500">{{ $this->trip === 'morning' ? __('At school') : __('Dropped off') }}</dt><dd class="text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">{{ $counts->get('dropped', 0) }}</dd></div>
                <div class="rounded-lg border border-zinc-200 bg-white py-2 dark:border-zinc-700/80 dark:bg-zinc-900"><dt class="text-xs text-zinc-500">{{ __('Not marked') }}</dt><dd class="text-xl font-semibold tabular-nums text-zinc-900 dark:text-zinc-100">{{ $counts->get('unmarked', 0) }}</dd></div>
            </dl>

            @if ($sheet->isEmpty())
                <flux:text class="text-center">{{ __('Nobody rides this trip.') }}</flux:text>
            @endif

            <div class="flex flex-col gap-4" data-test="trip-sheet">
                @foreach ($sheet->groupBy(fn ($row) => $row['rider']->route_stop_id) as $stopId => $rows)
                    @php $stop = $rows->first()['rider']->stop; @endphp
                    <section wire:key="stop-{{ $stopId }}">
                        <div class="mb-1.5 flex items-baseline justify-between gap-3 px-1">
                            <flux:heading size="sm">{{ $stop->name }}</flux:heading>
                            <span class="text-xs tabular-nums text-zinc-500">{{ $time($this->trip === 'morning' ? $stop->morning_at : $stop->afternoon_at) }}</span>
                        </div>
                        <ul class="divide-y divide-zinc-100 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-700/80 dark:bg-zinc-900">
                            @foreach ($rows as $row)
                                @php $rider = $row['rider']; $mark = $row['mark']; $status = $mark?->status; $s = $rider->student; $away = $row['away']; @endphp
                                <li class="flex flex-col gap-2 px-4 py-3" wire:key="r-{{ $rider->student_id }}">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="truncate font-medium text-zinc-900 dark:text-zinc-100">{{ $s->full_name }}</p>
                                            @if ($rider->must_be_met)<p class="mt-0.5 flex items-center gap-1 text-xs font-medium text-sky-700 dark:text-sky-400"><flux:icon.hand-raised variant="micro" />{{ __('Must be met') }}</p>@endif
                                            @if ($away)<p class="mt-0.5 flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-400" data-test="away"><flux:icon.calendar-days variant="micro" />{{ __('Parent says: not taking the bus') }}@if ($away->note) · {{ $away->note }}@endif</p>@endif
                                        </div>
                                        @if ($status)
                                            <flux:badge size="sm" :color="match ($status) { TripStatus::OnBoard => 'sky', TripStatus::DroppedOff => 'green', TripStatus::BackToSchool => 'amber', TripStatus::NotHere => 'zinc' }">{{ $status->label($this->trip) }}</flux:badge>
                                        @endif
                                    </div>
                                    @if ($mark?->collector_name)
                                        <p class="text-xs text-zinc-500">{{ __('Handed to :name at :time', ['name' => $mark->collector_name, 'time' => $mark->marked_at->format('H:i')]) }}</p>
                                    @endif
                                    @if ($status === null || $status === TripStatus::NotHere)
                                        <div class="grid grid-cols-2 gap-2">
                                            <flux:button wire:click="mark({{ $s->id }}, 'on')" variant="primary" icon="check">{{ __('On the bus') }}</flux:button>
                                            @if ($status === null)<flux:button wire:click="mark({{ $s->id }}, 'not_here')">{{ __('Not here') }}</flux:button>@endif
                                        </div>
                                    @elseif ($status === TripStatus::OnBoard && $this->trip === 'afternoon')
                                        <div class="grid grid-cols-2 gap-2">
                                            @if ($rider->must_be_met)
                                                <flux:button wire:click="startHandover({{ $s->id }})" variant="primary" icon="hand-raised">{{ __('Hand over') }}</flux:button>
                                            @else
                                                <flux:button wire:click="mark({{ $s->id }}, 'dropped')" variant="primary" icon="map-pin">{{ __('Dropped off') }}</flux:button>
                                            @endif
                                            <flux:button wire:click="mark({{ $s->id }}, 'returned')" wire:confirm="{{ __('Bring :name back to school? The office will see it.', ['name' => $s->first_name]) }}">{{ __('Back to school') }}</flux:button>
                                        </div>
                                    @elseif ($status === TripStatus::OnBoard)
                                        <flux:button size="sm" variant="ghost" wire:click="mark({{ $s->id }}, 'not_here')" class="self-start">{{ __('Not on the bus after all') }}</flux:button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            @if ($sheet->isNotEmpty())
                <div class="sticky bottom-3 z-10">
                    @if ($trip->finished_at)
                        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-center text-sm text-green-800 dark:border-green-900/60 dark:bg-green-950/40 dark:text-green-300">
                            {{ __('Finished at :time.', ['time' => $trip->finished_at->format('H:i')]) }}
                        </div>
                    @else
                        <flux:button wire:click="finish" variant="primary" class="w-full shadow-lg" icon="flag">{{ $this->trip === 'morning' ? __('Arrived at school') : __('Finish the trip') }}</flux:button>
                    @endif
                </div>
            @endif
        @endif
    @endif

    <flux:modal name="handover" class="w-full md:w-[30rem]">
        @if ($pupil = $this->handoverStudent())
            @php $o = $this->options(); @endphp
            <div class="flex flex-col gap-4">
                <div>
                    <flux:heading size="lg">{{ __('Hand over :name', ['name' => $pupil->first_name]) }}</flux:heading>
                    <flux:text>{{ __(':name must be met. Hand them only to someone below; otherwise bring them back to school.', ['name' => $pupil->first_name]) }}</flux:text>
                </div>

                @foreach ($o['restrictions'] as $x)
                    <div class="flex items-center gap-3 rounded-lg border border-red-300 bg-red-50 p-3 dark:border-red-900 dark:bg-red-950/40" role="alert">
                        @if ($x->photo_path)<img src="{{ $photo('restriction', $x->id) }}" alt="" class="size-12 shrink-0 rounded-lg object-cover ring-2 ring-red-600">@endif
                        <p class="text-sm text-red-800 dark:text-red-300"><strong>{{ __('Never hand to :name.', ['name' => $x->name]) }}</strong> {{ $x->description }}</p>
                    </div>
                @endforeach

                @php
                    $people = collect();
                    foreach ($o['guardians'] as $g) { $people->push(['kind' => 'guardian', 'id' => $g->guardian_id, 'name' => $g->guardian->name, 'about' => $g->relationship->label(), 'photo' => null, 'code' => null]); }
                    foreach ($o['persons'] as $p) { $people->push(['kind' => 'pickup_person', 'id' => $p->pickup_person_id, 'name' => $p->person->name, 'about' => $p->person->relationship, 'photo' => $p->person->photo_path ? $photo('person', $p->pickup_person_id) : null, 'code' => __('Their pickup PIN')]); }
                    foreach ($o['substitutes'] as $sub) { $people->push(['kind' => 'substitute', 'id' => $sub->id, 'name' => $sub->name, 'about' => __('Today only').' · '.$sub->relationship, 'photo' => $sub->photo_path ? $photo('substitute', $sub->id) : null, 'code' => __('One-time code')]); }
                @endphp

                @if ($people->isEmpty())
                    <flux:text>{{ __('Nobody is on :name\'s approved pickup list.', ['name' => $pupil->first_name]) }}</flux:text>
                @else
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-medium">{{ __('Who is collecting?') }}</legend>
                        @foreach ($people as $p)
                            @php $chosen = $collector['kind'] === $p['kind'] && (int) $collector['id'] === $p['id']; @endphp
                            <div wire:key="c-{{ $p['kind'] }}-{{ $p['id'] }}" @class(['rounded-lg border p-3', 'border-zinc-900 dark:border-zinc-200' => $chosen, 'border-zinc-200 dark:border-zinc-700' => ! $chosen])>
                                <button type="button" wire:click="pickCollector('{{ $p['kind'] }}', {{ $p['id'] }})" class="flex w-full items-center gap-3 text-start focus-visible:outline-none" aria-pressed="{{ $chosen ? 'true' : 'false' }}">
                                    @if ($p['photo'])<img src="{{ $p['photo'] }}" alt="" class="size-14 shrink-0 rounded-lg object-cover">@else<span class="flex size-14 shrink-0 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-800"><flux:icon.user class="size-6 text-zinc-400" /></span>@endif
                                    <span><span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $p['name'] }}</span><span class="block text-xs text-zinc-500">{{ $p['about'] }}</span></span>
                                </button>
                                @if ($chosen)
                                    <div class="mt-3 flex flex-col gap-3">
                                        @if ($p['code'])
                                            <div><flux:input wire:model="collector.code" :label="$p['code']" inputmode="numeric" autocomplete="off" /><flux:error name="code" /></div>
                                        @endif
                                        <flux:checkbox wire:model="collector.face_checked" :label="$p['photo'] ? __('Face matches the photo') : __('I know this person or have checked their ID')" />
                                        <flux:error name="face_checked" />
                                        <flux:error name="id" />
                                        <flux:button variant="primary" wire:click="handOver" icon="check">{{ __('Hand over to :name', ['name' => $p['name']]) }}</flux:button>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                        <flux:error name="kind" />
                    </fieldset>
                @endif

                <flux:button wire:click="backToSchool" icon="arrow-uturn-left">{{ __('Nobody approved is here: back to school') }}</flux:button>
            </div>
        @endif
    </flux:modal>
</div>
