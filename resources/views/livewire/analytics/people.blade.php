@php use App\Support\Analytics\Figure; @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="analytics-people">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Pupils and families') }}</flux:heading>
            <flux:text>{{ __('Who is on roll, who joined and left, where applications stand, and how many families came to PTA meetings.') }}</flux:text>
        </div>
        @include('livewire.analytics.filters', ['withClass' => false, 'export' => 'people'])
    </div>

    @if ($figures === null)
        <flux:callout icon="calendar-days">
            <flux:callout.heading>{{ __('No term yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Figures appear once the academic year and its terms are set up.') }}</flux:callout.text>
        </flux:callout>
    @else
        @php
            $f = $figures;
            $t = $f['totals'];
            $onRoll = $t['girls'] + $t['boys'] + $t['unknown'];
            $past = array_values(array_filter($f['meetings'], fn ($m) => $m['past']));
        @endphp
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="kpis">
            <x-analytics.kpi icon="user-group" :label="__('Pupils on roll')" :value="Figure::format($onRoll)"
                :sub="__(':girls girls, :boys boys', ['girls' => number_format($t['girls']), 'boys' => number_format($t['boys'])]).($t['unknown'] ? ' · '.__(':n not recorded', ['n' => $t['unknown']]) : '')" />
            <x-analytics.kpi icon="arrow-right-end-on-rectangle" :label="__('Joined this term')" :value="Figure::format($t['joined'])" :sub="__('Admitted after the first day of term')" />
            <x-analytics.kpi icon="arrow-left-start-on-rectangle" :label="__('Left this term')" :value="Figure::format($t['left'])" :sub="__('Withdrawn or transferred out')" />
            <x-analytics.kpi icon="inbox-stack" :label="__('Applications this year')" :value="Figure::format($f['received'])"
                :sub="__(':n admitted so far', ['n' => $f['admitted']])" :href="auth()->user()->can('view-applications') ? route('admissions.applications') : null" />
        </div>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="by-class">
            <flux:heading>{{ __('On roll by class') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('Girls and boys in each class. The longest bar is the largest class.') }}</flux:text>
            @if ($f['classes'] === [])
                <flux:text class="py-8 text-center">{{ __('No pupils on roll yet.') }}</flux:text>
            @else
                <x-chart.stacked :share="false" :caption="__('Pupils by class and gender')"
                    :keys="array_values(array_filter([['name' => __('Girls'), 'tone' => 'series-1'], ['name' => __('Boys'), 'tone' => 'series-2'], $t['unknown'] ? ['name' => __('Not recorded'), 'tone' => 'viz-grid'] : null]))"
                    :rows="array_map(fn ($c) => ['label' => $c['label'], 'parts' => $t['unknown'] ? [$c['girls'], $c['boys'], $c['unknown']] : [$c['girls'], $c['boys']]], $f['classes'])" />
            @endif
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="applications">
                <flux:heading>{{ __('Where applications stand') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Applications received this academic year, by where each one is now.') }}</flux:text>
                @if ($f['received'] === 0)
                    <flux:text class="py-8 text-center">{{ __('No applications this year yet.') }}</flux:text>
                @else
                    <x-chart.bars :name="__('Applications')" :caption="__('Applications by status')"
                        :rows="array_map(fn ($a) => ['label' => __($a['label']), 'value' => $a['count'],
                            'tone' => in_array($a['status'], ['declined', 'withdrawn'], true) ? 'viz-grid' : ($a['status'] === 'admitted' ? 'good' : 'series-1')], $f['applications'])" />
                @endif
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="meetings">
                <flux:heading>{{ __('PTA meetings this term') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Times booked in the app, walk-ins, and families seen.') }}</flux:text>
                @forelse ($f['meetings'] as $m)
                    <div class="flex items-center gap-4 border-t border-zinc-100 py-3 first-of-type:border-0 dark:border-zinc-800">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-zinc-800 dark:text-zinc-100">{{ $m['title'] }}</p>
                            <p class="text-sm text-zinc-500">{{ $m['when'] }}</p>
                        </div>
                        <dl class="grid grid-cols-3 gap-4 text-right text-sm tabular-nums">
                            <div><dt class="text-xs text-zinc-500">{{ __('Booked') }}</dt><dd class="font-medium text-zinc-800 dark:text-zinc-100">{{ $m['booked'] }}</dd></div>
                            <div><dt class="text-xs text-zinc-500">{{ __('Walk-ins') }}</dt><dd class="font-medium text-zinc-800 dark:text-zinc-100">{{ $m['walk_ins'] }}</dd></div>
                            <div><dt class="text-xs text-zinc-500">{{ __('Came') }}</dt><dd class="font-medium text-zinc-800 dark:text-zinc-100">{{ $m['past'] ? Figure::format($m['turnout'], 'percent') : __('to come') }}</dd></div>
                        </dl>
                    </div>
                @empty
                    <flux:text class="py-8 text-center">{{ __('No PTA meeting this term.') }}</flux:text>
                @endforelse
            </section>
        </div>
    @endif
</div>
