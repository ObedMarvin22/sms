@php
    use App\Support\Analytics\Figure;
    use Carbon\CarbonImmutable;
    $week = fn (string $d) => CarbonImmutable::parse($d)->format('j M');
@endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="analytics-fees">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Fees') }}</flux:heading>
            <flux:text>{{ __('Every total here comes from the finance reports, so the two always agree.') }}</flux:text>
        </div>
        @include('livewire.analytics.filters', ['export' => 'fees'])
    </div>

    @if ($figures === null)
        <flux:callout icon="calendar-days">
            <flux:callout.heading>{{ __('No term yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Figures appear once the academic year and its terms are set up.') }}</flux:callout.text>
        </flux:callout>
    @else
        @php
            $f = $figures;
            $plans = $f['plans']['on_track'] + $f['plans']['behind'];
        @endphp
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="kpis">
            <x-analytics.kpi icon="document-text" :label="__('Billed this term')" :value="Figure::format($f['billed'], 'money')"
                :sub="__('After discounts and scholarships')" :href="route('reports.billing')" />
            <x-analytics.kpi icon="check-badge" :label="__('Bills paid')" :value="Figure::format($f['rate'], 'percent')"
                :sub="__(':paid of this term\'s bills', ['paid' => Figure::format($f['paid'], 'money')])" :href="route('reports.billing')" />
            <x-analytics.kpi icon="banknotes" :label="__('Money in this term')" :value="Figure::format($f['collected'], 'money')"
                :sub="__('Including old balances paid')" :spark="array_column($f['weeks'], 'cumulative')" :spark-label="__('Collected so far, by week')" :href="route('reports.collections')" />
            <x-analytics.kpi icon="exclamation-circle" :label="__('Owed now')" :value="Figure::format($f['owing'], 'money')"
                :sub="trans_choice(':count pupil|:count pupils', $f['debtors']).' · '.__(':overdue overdue', ['overdue' => Figure::format($f['overdue'], 'money')])" :href="route('reports.debtors')" />
        </div>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="cumulative">
            <flux:heading>{{ __('Collected through the term') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('Money in so far, week by week, against what this term billed.') }}</flux:text>
            @if ($f['weeks'] === [])
                <flux:text class="py-10 text-center">{{ __('The term has not started.') }}</flux:text>
            @else
                <x-chart.line format="money" :caption="__('Collected through the term')" :labels="array_map($week, array_column($f['weeks'], 'start'))"
                    :max="\App\Support\Analytics\Figure::niceCeiling((float) max($f['billed'], end($f['weeks'])['cumulative'] ?? 0))"
                    :series="[
                        ['name' => __('Collected so far'), 'values' => array_column($f['weeks'], 'cumulative')],
                        ['name' => __('Billed this term'), 'values' => array_fill(0, count($f['weeks']), $f['billed'])],
                    ]" />
            @endif
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="methods">
                <flux:heading>{{ __('How families paid') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Money in this term by method.') }}</flux:text>
                @if ($f['methods'] === [])
                    <flux:text class="py-8 text-center">{{ __('No payments this term yet.') }}</flux:text>
                @else
                    <x-chart.bars format="money" :name="__('Collected')" :caption="__('Money in by method')"
                        :rows="array_map(fn ($m) => ['label' => $m['label'], 'value' => $m['total'], 'note' => trans_choice(':count payment|:count payments', $m['count'])], $f['methods'])" />
                @endif
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="ages">
                <flux:heading>{{ __('How long it has been owed') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Payments clear the oldest charges first; these add up to what is owed now.') }}</flux:text>
                @if ($f['owing'] === 0)
                    <p class="flex items-center gap-2 py-6 text-sm text-zinc-600 dark:text-zinc-400"><flux:icon.check-circle variant="mini" class="text-green-600" />{{ __('Nothing is owed.') }}</p>
                @else
                    @php $tones = ['seq-200', 'seq-400', 'seq-600', 'critical']; @endphp
                    <x-chart.bars format="money" :name="__('Owed')" :caption="__('Owed by age')"
                        :rows="array_map(fn ($a, $i) => ['label' => __($a['label']), 'value' => $a['total'], 'tone' => $tones[$i]], $f['ages'], array_keys($f['ages']))" />
                @endif
            </section>
        </div>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="classes">
            <flux:heading>{{ __('By class') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('This term\'s bills: paid and still owed. The longest bar is the largest bill total.') }}</flux:text>
            @if ($f['classes'] === [])
                <flux:text class="py-8 text-center">{{ __('No bills this term yet.') }}</flux:text>
            @else
                <x-chart.stacked format="money" :share="false" :caption="__('Bills by class')"
                    :keys="[['name' => __('Paid'), 'tone' => 'series-1'], ['name' => __('Owed'), 'tone' => 'series-2']]"
                    :rows="array_map(fn ($c) => ['label' => $c['class'].($c['rate'] !== null ? ' · '.Figure::format($c['rate'], 'percent') : ''), 'parts' => [$c['paid'], $c['owing']]], $f['classes'])" />
            @endif
        </section>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="plans">
            <flux:heading>{{ __('Instalment plans') }}</flux:heading>
            @if ($plans === 0)
                <flux:text size="sm" class="mt-1">{{ __('No family pays this term in instalments.') }}</flux:text>
            @else
                <flux:text size="sm" class="mb-4">{{ __('Families paying this term in instalments: up to date, or behind on an instalment whose day has passed.') }}</flux:text>
                <x-chart.stacked :caption="__('Instalment plans')"
                    :keys="[['name' => __('Up to date'), 'tone' => 'good'], ['name' => __('Behind'), 'tone' => 'critical']]"
                    :rows="[['label' => trans_choice(':count family|:count families', $plans), 'parts' => [$f['plans']['on_track'], $f['plans']['behind']]]]" />
            @endif
        </section>
    @endif
</div>
