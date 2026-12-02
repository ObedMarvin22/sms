@php use App\Support\Analytics\Figure; @endphp
<div class="flex flex-col gap-4" data-test="my-class">
    @foreach ($panels as $p)
        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <flux:heading>{{ __('My class: :stream', ['stream' => $p['stream']]) }}</flux:heading>
                    <flux:text size="sm">{{ __('This term so far.') }}</flux:text>
                </div>
                @if ($p['taken'])
                    <flux:badge color="green" icon="check" size="sm">{{ __('Register taken today') }}</flux:badge>
                @else
                    <flux:button size="sm" variant="primary" icon="clipboard-document-check" :href="route('attendance.register')" wire:navigate>{{ __('Take today\'s register') }}</flux:button>
                @endif
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div class="flex items-end justify-between gap-3 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/60">
                    <div>
                        <p class="text-xs text-zinc-500">{{ __('Attendance') }}</p>
                        <p class="text-xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ Figure::format($p['rate'], 'percent') }}</p>
                    </div>
                    <x-chart.spark :values="$p['weeks']" :label="__('Attendance by week')" />
                </div>
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/60">
                    <p class="text-xs text-zinc-500">{{ __('Below :n%', ['n' => $this->line()]) }}</p>
                    <p class="text-xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ count($p['below']) }}</p>
                </div>
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/60">
                    <p class="text-xs text-zinc-500">{{ __('Average score') }}</p>
                    <p class="text-xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ Figure::format($p['average'], 'score') }}</p>
                    @if ($p['average'] === null)<p class="text-xs text-zinc-500">{{ __('Once results are compiled') }}</p>@endif
                </div>
            </div>
            @if ($p['below'] !== [])
                <div class="mt-4">
                    <p class="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ __('Pupils to follow up') }}</p>
                    <ul class="flex flex-wrap gap-2">
                        @foreach (array_slice($p['below'], 0, 12) as $pupil)
                            <li class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 px-2.5 py-1 text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">
                                {{ $pupil['name'] }} <span class="tabular-nums text-red-700 dark:text-red-400">{{ Figure::format($pupil['rate'], 'percent') }}</span>
                            </li>
                        @endforeach
                        @if (count($p['below']) > 12)<li class="px-2 py-1 text-sm text-zinc-500">{{ __('and :n more', ['n' => count($p['below']) - 12]) }}</li>@endif
                    </ul>
                </div>
            @endif
        </section>
    @endforeach
</div>
