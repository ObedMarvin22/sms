@php
    use App\Actions\Analytics\ResultFigures;
    use App\Support\Analytics\Figure;
    $change = function (?float $now, ?float $before): ?array {
        if ($now === null || $before === null) {
            return null;
        }
        $d = round($now - $before, 1);
        return ['d' => $d, 'text' => sprintf('%+.1f', $d)];
    };
@endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="analytics-results">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="xl">{{ __('Results') }}</flux:heading>
            <flux:text>{{ __('From the compiled term results: each pupil\'s total out of 100 in each subject, as on the report card. :pass or more is a pass.', ['pass' => ResultFigures::PASS_MARK]) }}</flux:text>
        </div>
        @include('livewire.analytics.filters', ['export' => 'results'])
    </div>

    @if ($figures === null || $figures['count'] === 0)
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-14 text-center dark:border-zinc-700" data-test="results-empty">
            <flux:icon.trophy class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No results for this term yet') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('Results appear here once teachers have submitted their marks and the class results are compiled.') }}</flux:text>
            @can('grades.approve')
                <flux:button size="sm" :href="route('assessment.progress')" wire:navigate>{{ __('See marking progress') }}</flux:button>
            @endcan
        </div>
    @else
        @php
            $f = $figures;
            $prev = $f['previous'];
            $avgChange = $change($f['average'], $prev['average'] ?? null);
            $passChange = $change($f['pass'], $prev['pass'] ?? null);
        @endphp
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="kpis">
            <x-analytics.kpi icon="academic-cap" :label="__('Average score')" :value="Figure::format($f['average'], 'score')"
                :sub="__('Out of 100, across every subject')"
                :delta="$avgChange ? __(':d on :term', ['d' => $avgChange['text'], 'term' => $prev['name']]) : null"
                :trend="$avgChange ? ($avgChange['d'] > 0 ? 'up' : ($avgChange['d'] < 0 ? 'down' : 'flat')) : null" :good="$avgChange && $avgChange['d'] != 0 ? $avgChange['d'] > 0 : null" />
            <x-analytics.kpi icon="check-badge" :label="__('Pass rate')" :value="Figure::format($f['pass'], 'percent')"
                :sub="__('Results of :pass or more', ['pass' => ResultFigures::PASS_MARK])"
                :delta="$passChange ? __(':d pts on :term', ['d' => $passChange['text'], 'term' => $prev['name']]) : null"
                :trend="$passChange ? ($passChange['d'] > 0 ? 'up' : ($passChange['d'] < 0 ? 'down' : 'flat')) : null" :good="$passChange && $passChange['d'] != 0 ? $passChange['d'] > 0 : null" />
            <x-analytics.kpi icon="user-group" :label="__('Pupils with results')" :value="Figure::format($f['pupils'])" :sub="trans_choice(':count subject result|:count subject results', $f['count'])" />
            <x-analytics.kpi icon="arrow-trending-down" :label="__('Averages that fell')" :value="$prev ? Figure::format(count($f['falling'])) : '—'"
                :sub="$prev ? __('By :n points or more since :term', ['n' => (int) ResultFigures::FALL, 'term' => $prev['name']]) : __('No earlier term to compare')" />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="by-class">
                <flux:heading>{{ __('By class') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Average score, with the pass rate beside it.') }}</flux:text>
                <x-chart.bars format="score" :max="100" :name="__('Average')" :caption="__('Average score by class')"
                    :rows="array_map(fn ($c) => ['label' => $c['label'], 'value' => $c['average'], 'note' => __(':rate pass', ['rate' => Figure::format($c['pass'], 'percent')]),
                        'href' => route('analytics.results', ['class' => $c['class_id'], 'term' => $termId ?: null])], $f['classes'])" />
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="by-subject">
                <flux:heading>{{ __('By subject') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Strongest first.') }}</flux:text>
                <x-chart.bars format="score" :max="100" :name="__('Average')" :caption="__('Average score by subject')"
                    :rows="array_map(fn ($s) => ['label' => $s['label'], 'value' => $s['average'], 'note' => __(':rate pass', ['rate' => Figure::format($s['pass'], 'percent')]),
                        'tone' => $s['pass'] !== null && $s['pass'] < 50 ? 'serious' : 'series-1'], $f['subjects'])" />
            </section>
        </div>

        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="bands">
            <flux:heading>{{ __('How results spread') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('Each subject\'s results by score band, as shares of the subject.') }}</flux:text>
            <x-chart.stacked :caption="__('Results by score band and subject')"
                :keys="array_map(fn ($b, $i) => ['name' => __($b['label']), 'tone' => ['seq-700', 'seq-500', 'seq-300', 'seq-200', 'serious'][$i]], ResultFigures::BANDS, array_keys(ResultFigures::BANDS))"
                :rows="array_map(fn ($s) => ['label' => $s['label'], 'parts' => $s['bands']], $f['subjects'])" />
        </section>

        @if ($prev)
            <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900" data-test="term-on-term">
                <div class="p-4 pb-2">
                    <flux:heading>{{ __('This term against :term', ['term' => $prev['name']]) }}</flux:heading>
                    <flux:text size="sm">{{ __('Average score by subject. A subject not taught last term shows a dash.') }}</flux:text>
                </div>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column class="ps-4">{{ __('Subject') }}</flux:table.column>
                        <flux:table.column align="end">{{ $prev['name'] }}</flux:table.column>
                        <flux:table.column align="end">{{ __('This term') }}</flux:table.column>
                        <flux:table.column align="end" class="pe-4">{{ __('Change') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($f['subjects'] as $s)
                            @php $c = $change($s['average'], $s['before']); @endphp
                            <flux:table.row :key="'s'.$s['subject_id']">
                                <flux:table.cell class="ps-4 font-medium">{{ $s['label'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($s['before'], 'score') }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($s['average'], 'score') }}</flux:table.cell>
                                <flux:table.cell align="end" class="pe-4 tabular-nums">
                                    @if ($c)
                                        <span @class(['inline-flex items-center gap-1 font-medium', 'text-green-700 dark:text-green-400' => $c['d'] > 0, 'text-red-700 dark:text-red-400' => $c['d'] < 0, 'text-zinc-500' => $c['d'] == 0])>
                                            <flux:icon :name="$c['d'] > 0 ? 'arrow-up-right' : ($c['d'] < 0 ? 'arrow-down-right' : 'arrow-right')" variant="micro" class="size-3.5" />{{ $c['text'] }}
                                        </span>
                                    @else
                                        <span class="text-zinc-400">—</span>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900" data-test="falling">
                <div class="p-4 pb-2">
                    <flux:heading>{{ __('Pupils whose average fell') }}</flux:heading>
                    <flux:text size="sm">{{ __('By :n points or more since :term, biggest fall first. Worth a word with the class teacher.', ['n' => (int) ResultFigures::FALL, 'term' => $prev['name']]) }}</flux:text>
                </div>
                @if ($f['falling'] === [])
                    <p class="flex items-center gap-2 px-4 pb-6 pt-2 text-sm text-zinc-600 dark:text-zinc-400"><flux:icon.check-circle variant="mini" class="text-green-600" />{{ __('No pupil\'s average fell that far.') }}</p>
                @else
                    <flux:table>
                        <flux:table.columns>
                            <flux:table.column class="ps-4">{{ __('Pupil') }}</flux:table.column>
                            <flux:table.column>{{ __('Class') }}</flux:table.column>
                            <flux:table.column align="end">{{ $prev['name'] }}</flux:table.column>
                            <flux:table.column align="end">{{ __('This term') }}</flux:table.column>
                            <flux:table.column align="end" class="pe-4">{{ __('Change') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($allFalling ? $f['falling'] : array_slice($f['falling'], 0, 10) as $p)
                                <flux:table.row :key="'f'.$p['student_id']">
                                    <flux:table.cell class="ps-4">
                                        @can('students.view')<a href="{{ route('students.show', $p['student_id']) }}" wire:navigate class="font-medium hover:underline">{{ $p['name'] }}</a>@else<span class="font-medium">{{ $p['name'] }}</span>@endcan
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $p['stream'] }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($p['before'], 'score') }}</flux:table.cell>
                                    <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($p['now'], 'score') }}</flux:table.cell>
                                    <flux:table.cell align="end" class="pe-4 tabular-nums font-medium text-red-700 dark:text-red-400">{{ sprintf('%+.1f', $p['change']) }}</flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                    @if (count($f['falling']) > 10 && ! $allFalling)
                        <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700"><flux:button size="sm" variant="ghost" wire:click="$set('allFalling', true)">{{ __('Show all :n', ['n' => count($f['falling'])]) }}</flux:button></div>
                    @endif
                @endif
            </section>
        @endif

        @if ($f['teachers'] !== [])
            <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900" data-test="teachers">
                <div class="flex flex-wrap items-start justify-between gap-3 p-4 pb-2">
                    <div>
                        <flux:heading>{{ __('By teacher') }}</flux:heading>
                        <flux:text size="sm">{{ __('The results of the subjects and classes each teacher taught this term.') }}</flux:text>
                    </div>
                    <flux:badge color="amber" icon="lock-closed" size="sm">{{ __('For internal use') }}</flux:badge>
                </div>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column class="ps-4" sortable :sorted="$teacherSort === 'name'" direction="asc" wire:click="$set('teacherSort', 'name')">{{ __('Teacher') }}</flux:table.column>
                        <flux:table.column>{{ __('Teaches') }}</flux:table.column>
                        <flux:table.column align="end" sortable :sorted="$teacherSort === 'count'" direction="desc" wire:click="$set('teacherSort', 'count')">{{ __('Results') }}</flux:table.column>
                        <flux:table.column align="end" sortable :sorted="$teacherSort === 'average'" direction="desc" wire:click="$set('teacherSort', 'average')">{{ __('Average') }}</flux:table.column>
                        <flux:table.column align="end" class="pe-4" sortable :sorted="$teacherSort === 'pass'" direction="desc" wire:click="$set('teacherSort', 'pass')">{{ __('Pass rate') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($this->sortedTeachers($f['teachers']) as $t)
                            <flux:table.row :key="'t'.$t['staff_id']">
                                <flux:table.cell class="ps-4 font-medium">{{ $t['name'] }}</flux:table.cell>
                                <flux:table.cell class="text-zinc-500">{{ $t['teaches'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ number_format($t['count']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($t['average'], 'score') }}</flux:table.cell>
                                <flux:table.cell align="end" class="pe-4 tabular-nums">{{ Figure::format($t['pass'], 'percent') }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>
        @endif
    @endif
</div>
