@php $board = $this->board(); $back = $this->backAtSchool(); @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="transport-today" wire:poll.15s>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Transport today') }}</flux:heading>
            <flux:text>{{ now()->format('l j F') }} · {{ __('updates every 15 seconds') }}</flux:text>
        </div>
        <flux:button icon="map-pin" :href="route('transport.bus')" wire:navigate>{{ __('Mark a trip') }}</flux:button>
    </div>

    @if ($back->isNotEmpty())
        <section class="rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30" role="alert" data-test="back-at-school">
            <div class="flex items-center gap-2">
                <flux:icon.arrow-uturn-left class="size-5 text-amber-700 dark:text-amber-400" />
                <flux:heading>{{ trans_choice(':count pupil brought back to school|:count pupils brought back to school', $back->count()) }}</flux:heading>
            </div>
            <flux:text size="sm" class="mt-1">{{ __('Nobody approved met them at their stop. They wait to be collected at the gate.') }}</flux:text>
            <ul class="mt-3 divide-y divide-amber-200 text-sm dark:divide-amber-900/50">
                @foreach ($back as $m)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-0.5 py-2" wire:key="back-{{ $m->id }}">
                        <span class="flex-1 font-medium text-zinc-900 dark:text-zinc-100">{{ $m->student->full_name }}</span>
                        <span class="text-zinc-600 dark:text-zinc-400">{{ $m->trip->route->name }} · {{ $m->stop?->name }}</span>
                        <span class="tabular-nums text-xs text-zinc-500">{{ $m->marked_at->format('H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($board->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.truck class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No routes running') }}</flux:heading>
            <flux:button size="sm" :href="route('transport.routes')" wire:navigate>{{ __('Routes and buses') }}</flux:button>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900">
            <table class="w-full min-w-[40rem] text-sm" data-test="board">
                <thead>
                    <tr class="border-b border-zinc-200 text-start text-xs text-zinc-500 dark:border-zinc-700/80">
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Route') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Morning') }}</th>
                        <th scope="col" class="px-4 py-2.5 text-start font-medium">{{ __('Afternoon') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($board as $row)
                        <tr wire:key="route-{{ $row['route']->id }}">
                            <th scope="row" class="px-4 py-3 text-start align-top font-normal">
                                <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $row['route']->name }}</span>
                                <span class="block text-xs text-zinc-500">{{ $row['route']->bus?->name ?? __('No bus') }}</span>
                            </th>
                            @foreach ($row['trips'] as $t => $cell)
                                @php $c = $cell['counts']; $trip = $cell['trip']; @endphp
                                <td class="px-4 py-3 align-top">
                                    @if ($trip === null)
                                        <span class="text-zinc-500">{{ __('Not started') }}</span>
                                        <span class="block text-xs text-zinc-500">{{ trans_choice(':count rider|:count riders', $cell['riders']) }}</span>
                                    @else
                                        <span class="flex items-center gap-2">
                                            @if ($trip->finished_at)
                                                <flux:badge size="sm" color="green">{{ __('Finished :time', ['time' => $trip->finished_at->format('H:i')]) }}</flux:badge>
                                            @else
                                                <flux:badge size="sm" color="sky">{{ __('On the road since :time', ['time' => $trip->started_at->format('H:i')]) }}</flux:badge>
                                            @endif
                                        </span>
                                        <span class="mt-1.5 flex flex-wrap gap-x-3 gap-y-0.5 text-xs tabular-nums text-zinc-600 dark:text-zinc-400">
                                            @if ($c['on'])<span>{{ __(':n on the bus', ['n' => $c['on']]) }}</span>@endif
                                            @if ($c['dropped'])<span>{{ $t === 'morning' ? __(':n at school', ['n' => $c['dropped']]) : __(':n dropped off', ['n' => $c['dropped']]) }}</span>@endif
                                            @if ($c['not_here'])<span>{{ __(':n not here', ['n' => $c['not_here']]) }}</span>@endif
                                            @if ($c['returned'])<span class="font-medium text-amber-700 dark:text-amber-400">{{ __(':n back to school', ['n' => $c['returned']]) }}</span>@endif
                                            @if ($c['unmarked'])<span>{{ __(':n not marked', ['n' => $c['unmarked']]) }}</span>@endif
                                        </span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
