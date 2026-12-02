@php
    use App\Support\Analytics\Figure;
    use Carbon\CarbonImmutable;
    $week = fn (string $d) => CarbonImmutable::parse($d)->format('j M');
    $below = $this->below();
@endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="analytics-attendance">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Attendance') }}</flux:heading>
            <flux:text>{{ __('Counted as the registers count it: present or late, of every mark made. Days with no register are left out.') }}</flux:text>
        </div>
        @include('livewire.analytics.filters', ['export' => 'attendance'])
    </div>

    @if ($figures === null)
        <flux:callout icon="calendar-days">
            <flux:callout.heading>{{ __('No term yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Figures appear once the academic year and its terms are set up.') }}</flux:callout.text>
        </flux:callout>
    @else
        @php
            $streams = $figures['streams'];
            $pupils = $figures['pupils'];
            $weeks = $figures['class'] ?? $figures['school'];
            $marked = array_sum(array_column($weeks, 'total'));
            $present = array_sum(array_column($weeks, 'present'));
            $late = array_sum(array_column($streams, 'late'));
            $missing = array_sum(array_column($streams, 'missing'));
            $flagged = count(array_filter($pupils, fn ($p) => $p['rate'] < $below));
            $list = $this->list($pupils);
        @endphp

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="kpis">
            <x-analytics.kpi icon="chart-bar" :label="__('Attendance this term')" :value="Figure::format(Figure::rate($present, $marked), 'percent')"
                :sub="__(':n marks made', ['n' => number_format($marked)])" :spark="array_column($weeks, 'rate')" :spark-label="__('By week')" />
            <x-analytics.kpi icon="clock" :label="__('Late arrivals')" :value="Figure::format($late)"
                :sub="__(':rate of marks', ['rate' => Figure::format(Figure::rate($late, $marked), 'percent')])" />
            <x-analytics.kpi icon="clipboard-document-check" :label="__('Registers not taken')" :value="Figure::format($missing)"
                :sub="__('School days to yesterday, all classes shown')" />
            <x-analytics.kpi icon="exclamation-triangle" :label="__('Below :n%', ['n' => $below])" :value="Figure::format($flagged)"
                :sub="trans_choice('pupil with persistent absence|pupils with persistent absence', $flagged)" />
        </div>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="trend">
            <flux:heading>{{ __('By week') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ $figures['class'] ? __(':class against the whole school.', ['class' => $this->schoolClass()?->name]) : __('The whole school, week by week.') }}</flux:text>
            @if (array_filter(array_column($figures['school'], 'rate'), fn ($r) => $r !== null) === [])
                <flux:text class="py-10 text-center">{{ __('No registers taken this term yet.') }}</flux:text>
            @else
                <x-chart.line format="percent" :max="100" min="auto" :caption="__('Attendance by week')" :labels="array_map($week, array_column($figures['school'], 'start'))"
                    :series="$figures['class']
                        ? [['name' => $this->schoolClass()?->name ?? '', 'values' => array_column($figures['class'], 'rate')], ['name' => __('Whole school'), 'values' => array_column($figures['school'], 'rate')]]
                        : [['name' => __('Whole school'), 'values' => array_column($figures['school'], 'rate')]]" />
            @endif
        </section>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="heat">
            <flux:heading>{{ __('Every class by week') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('Darker cells are weeks a class was further below full attendance.') }}</flux:text>
            @if ($streams === [])
                <flux:text class="py-10 text-center">{{ __('No classes with pupils on roll.') }}</flux:text>
            @else
                <x-chart.heat :caption="__('Attendance by class and week')" :empty="__('No register')"
                    :columns="array_map($week, array_keys($streams[0]['weeks']))"
                    :rows="array_map(fn ($s) => ['label' => $s['stream'], 'cells' => array_values($s['weeks'])], $streams)"
                    :steps="[
                        ['from' => 97, 'tone' => 'seq-100', 'label' => __('97% or more')],
                        ['from' => 94, 'tone' => 'seq-200', 'label' => '94–97%'],
                        ['from' => $below, 'tone' => 'seq-300', 'label' => $below.'–94%'],
                        ['from' => $below - 10, 'tone' => 'seq-500', 'label' => ($below - 10).'–'.$below.'%', 'dark' => true],
                        ['from' => 0, 'tone' => 'seq-700', 'label' => __('below :n%', ['n' => $below - 10]), 'dark' => true],
                    ]" />
            @endif
        </section>

        @php $gaps = array_values(array_filter($streams, fn ($s) => $s['missing'] > 0)); @endphp
        @if ($gaps !== [])
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="missing">
                <flux:heading>{{ __('Registers not taken') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('School days this term, up to yesterday, with no register for the class.') }}</flux:text>
                <x-chart.bars :name="__('Days')" :caption="__('Registers not taken by class')"
                    :rows="array_map(fn ($s) => ['label' => $s['stream'], 'value' => $s['missing'], 'tone' => 'serious'], $gaps)" />
            </section>
        @endif

        <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900" data-test="pupils">
            <div class="flex flex-col gap-4 p-4">
                <div>
                    <flux:heading>{{ $everyone ? __('Every pupil') : __('Pupils below :n%', ['n' => $below]) }}</flux:heading>
                    <flux:text size="sm">{{ __('This term so far. Excused days count as days not attended.') }}</flux:text>
                </div>
                <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                    <div class="w-full sm:w-64"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search name or class')" :aria-label="__('Search name or class')" /></div>
                    <flux:field variant="inline">
                        <flux:switch wire:model.live="everyone" />
                        <flux:label>{{ __('Show everyone') }}</flux:label>
                    </flux:field>
                    @if ($this->canSetThreshold())
                        <form wire:submit="saveThreshold" class="flex items-center gap-2 sm:ms-auto">
                            <flux:label for="threshold" class="whitespace-nowrap">{{ __('Flag below') }}</flux:label>
                            <div class="w-20"><flux:input id="threshold" wire:model="threshold" inputmode="numeric" maxlength="2" suffix="%" /></div>
                            <flux:button type="submit" size="sm">{{ __('Save') }}</flux:button>
                        </form>
                    @endif
                </div>
            </div>
            <flux:error name="threshold" class="px-4" />
            @if ($list['total'] === 0)
                <div class="flex flex-col items-center gap-2 px-4 pb-10 pt-4 text-center">
                    <flux:icon.check-circle class="size-8 text-green-600" />
                    <flux:text>{{ $search !== '' ? __('No pupil matches ":q".', ['q' => $search]) : __('No pupil is below :n% this term.', ['n' => $below]) }}</flux:text>
                </div>
            @else
                <flux:table>
                    <flux:table.columns>
                        @foreach (['name' => __('Pupil'), 'stream' => __('Class'), 'marked' => __('Days'), 'absent' => __('Absent'), 'late' => __('Late'), 'rate' => __('Attendance')] as $key => $label)
                            <flux:table.column sortable :sorted="$sort === $key" :direction="$direction" wire:click="sortBy('{{ $key }}')" :align="in_array($key, ['name', 'stream'], true) ? 'start' : 'end'">{{ $label }}</flux:table.column>
                        @endforeach
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($list['rows'] as $p)
                            <flux:table.row :key="'p'.$p['student_id']">
                                <flux:table.cell class="ps-4">
                                    @can('students.view')
                                        <a href="{{ route('students.show', $p['student_id']) }}" wire:navigate class="font-medium hover:underline">{{ $p['name'] }}</a>
                                    @else
                                        <span class="font-medium">{{ $p['name'] }}</span>
                                    @endcan
                                </flux:table.cell>
                                <flux:table.cell>{{ $p['stream'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $p['marked'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $p['absent'] }}@if ($p['excused'] > 0)<span class="text-zinc-500"> +{{ $p['excused'] }} {{ __('excused') }}</span>@endif</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $p['late'] }}</flux:table.cell>
                                <flux:table.cell align="end">
                                    <span @class(['inline-flex items-center gap-1 tabular-nums font-medium', 'text-red-700 dark:text-red-400' => $p['rate'] < $below])>
                                        @if ($p['rate'] < $below)<flux:icon.exclamation-triangle variant="micro" class="size-3.5" />@endif{{ Figure::format($p['rate'], 'percent') }}
                                    </span>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
                <div class="flex items-center justify-between gap-3 border-t border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700" data-test="pager">
                    <flux:text size="sm">{{ __(':from–:to of :total', ['from' => ($page - 1) * \App\Livewire\Analytics\Attendance::PER_PAGE + 1, 'to' => min($page * \App\Livewire\Analytics\Attendance::PER_PAGE, $list['total']), 'total' => $list['total']]) }}</flux:text>
                    <div class="flex gap-1">
                        <flux:button size="sm" variant="ghost" icon="chevron-left" wire:click="goTo({{ $page - 1 }})" :disabled="$page <= 1" :aria-label="__('Previous page')" />
                        <flux:button size="sm" variant="ghost" icon="chevron-right" wire:click="goTo({{ $page + 1 }})" :disabled="$page >= $list['pages']" :aria-label="__('Next page')" />
                    </div>
                </div>
            @endif
        </section>
    @endif
</div>
