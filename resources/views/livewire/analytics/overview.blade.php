@php
    use App\Support\Analytics\Figure;
    use Carbon\CarbonImmutable;
    $o = $figures['overview'];
    $f = $figures['fees'];
    $week = fn (string $d) => CarbonImmutable::parse($d)->format('j M');
    $pts = fn (?float $a, ?float $b) => $a === null || $b === null ? null : round($a - $b, 1);
@endphp
<div class="flex flex-col gap-6" data-test="analytics-overview">
    <div class="flex flex-col gap-4">
        <div>
            <flux:heading size="lg">{{ __('How the school is doing') }}</flux:heading>
            @if ($o)
                <flux:text>
                    {{ $o['term']['name'] }}, {{ CarbonImmutable::parse($o['term']['starts_on'])->format('j M') }} – {{ CarbonImmutable::parse($o['term']['ends_on'])->format('j M Y') }}
                    @unless ($o['term']['current']) · {{ __('figures to the end of that term') }} @endunless
                </flux:text>
            @endif
        </div>
        @include('livewire.analytics.filters', ['withClass' => false, 'glance' => true])
    </div>

    @if ($figures['failed'])
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="analytics-error">
            <flux:callout.heading>{{ __('The figures could not be worked out') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Nothing has changed in your records. Try again; if it keeps happening, tell Orange Tree support.') }}</flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" wire:click="refreshFigures">{{ __('Try again') }}</flux:button></x-slot>
        </flux:callout>
    @elseif (! $o)
        <flux:callout icon="calendar-days" data-test="analytics-empty">
            <flux:callout.heading>{{ __('No term yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Figures appear once the academic year and its terms are set up.') }}</flux:callout.text>
            @can(\App\Enums\PermissionKey::SettingsManage->value)
                <x-slot name="actions"><flux:button size="sm" :href="route('academic-years.index')" wire:navigate>{{ __('Set up the year') }}</flux:button></x-slot>
            @endcan
        </flux:callout>
    @else
        @php
            $a = $o['attendance'];
            $weeks = $a['weeks'];
            $known = array_values(array_filter(array_column($weeks, 'rate'), fn ($r) => $r !== null));
            $lastWeek = $known[count($known) - 1] ?? null;
            $weekBefore = $known[count($known) - 2] ?? null;
            $p = $o['pupils'];
            $change = $p['now'] - $p['atStart'];
        @endphp

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="kpis">
            <x-analytics.kpi icon="user-group" :label="__('Pupils on roll')" :value="Figure::format($p['now'])"
                :sub="__(':joined joined, :left left this term', ['joined' => $p['joined'], 'left' => $p['left']])"
                :delta="$change === 0 ? __('Same as the start of term') : sprintf('%+d %s', $change, __('since the start of term'))"
                :trend="$change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat')"
                :href="auth()->user()->can('students.view') ? route('students.index') : null" />

            @if ($o['term']['current'])
                @php $diff = $pts($a['today'], $a['term']); @endphp
                <x-analytics.kpi icon="check-circle" :label="__('Attendance today')" :value="Figure::format($a['today'], 'percent')"
                    :sub="$a['todayMarked'] > 0 ? __(':n pupils marked', ['n' => number_format($a['todayMarked'])]) : __('No register taken yet today')"
                    :delta="$diff === null ? null : sprintf('%+.1f %s', $diff, __('pts on the term average'))"
                    :trend="$diff === null ? null : ($diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'flat'))" :good="$diff === null || $diff == 0 ? null : $diff > 0"
                    :href="auth()->user()->can('attendance.edit_locked') ? route('attendance.today') : null" />
            @endif

            @php $wdiff = $pts($lastWeek, $weekBefore); @endphp
            <x-analytics.kpi icon="chart-bar" :label="__('Attendance this term')" :value="Figure::format($a['term'], 'percent')"
                :sub="__('Present or late, of every mark made')"
                :delta="$wdiff === null ? null : sprintf('%+.1f %s', $wdiff, __('pts last week on the week before'))"
                :trend="$wdiff === null ? null : ($wdiff > 0 ? 'up' : ($wdiff < 0 ? 'down' : 'flat'))" :good="$wdiff === null || $wdiff == 0 ? null : $wdiff > 0"
                :spark="array_column($weeks, 'rate')" :spark-label="__('Attendance by week')" :href="route('analytics.attendance')" />

            @if ($f)
                <x-analytics.kpi icon="banknotes" :label="__('Fees collected this term')" :value="Figure::format($f['collected'], 'money')"
                    :sub="$f['rate'] === null ? __('Nothing billed yet this term') : __(':rate of this term\'s bills paid', ['rate' => Figure::format($f['rate'], 'percent')])"
                    :spark="array_column($f['weeks'], 'total')" :spark-label="__('Collected by week')" :href="route('analytics.fees')" />
                <x-analytics.kpi icon="exclamation-circle" :label="__('Owed now')" :value="Figure::format($f['owing'], 'money')"
                    :sub="trans_choice(':count pupil owes|:count pupils owe', $f['debtors'])" :href="route('reports.debtors')" />
            @endif

            <x-analytics.kpi icon="inbox-stack" :label="__('Applications in progress')" :value="Figure::format($o['admissions']['open'])"
                :sub="trans_choice(':count waiting for a decision|:count waiting for a decision', $o['admissions']['toDecide'])"
                :delta="$o['admissions']['newThisWeek'] > 0 ? trans_choice(':count new this week|:count new this week', $o['admissions']['newThisWeek']) : null" trend="up"
                :href="auth()->user()->can('view-applications') ? route('admissions.applications') : null" />

            @if ($o['pta'])
                @php $m = $o['pta']; @endphp
                <x-analytics.kpi icon="chat-bubble-left-right" :label="$m['past'] ? __('PTA meeting turnout') : __('PTA meeting booked')"
                    :value="$m['past'] ? Figure::format(Figure::rate($m['came'], $m['booked']), 'percent') : Figure::format($m['booked'])"
                    :sub="$m['past'] ? __(':came of :booked booked families came', ['came' => $m['came'], 'booked' => $m['booked']]) : __('times booked for :when', ['when' => $m['when']])"
                    :href="auth()->user()->can('settings.manage') ? route('meetings.index') : null" />
            @endif
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="attendance-weeks">
                <flux:heading>{{ __('Attendance by week') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Weeks with no register are left blank, not counted as absent.') }}</flux:text>
                @if ($known === [])
                    <flux:text class="py-10 text-center">{{ __('No registers taken this term yet.') }}</flux:text>
                @else
                    <x-chart.line format="percent" :max="100" min="auto" :caption="__('Attendance by week')" :labels="array_map($week, array_column($weeks, 'start'))"
                        :series="[['name' => __('Attendance'), 'values' => array_column($weeks, 'rate')]]" />
                @endif
            </section>

            @if ($f)
                <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="fees-weeks">
                    <flux:heading>{{ __('Fees collected by week') }}</flux:heading>
                    <flux:text size="sm" class="mb-4">{{ __('Every payment recorded or paid online, less reversals.') }}</flux:text>
                    @if (array_sum(array_column($f['weeks'], 'total')) === 0)
                        <flux:text class="py-10 text-center">{{ __('No payments this term yet.') }}</flux:text>
                    @else
                        <x-chart.line format="money" :caption="__('Fees collected by week')" :labels="array_map($week, array_column($f['weeks'], 'start'))"
                            :series="[['name' => __('Collected'), 'values' => array_column($f['weeks'], 'total')]]" />
                    @endif
                </section>
            @endif

            @php
                $attention = array_values(array_filter([
                    $a['missing'] > 0 ? ['icon' => 'clipboard-document-check', 'text' => trans_choice(':count class has no register yet today|:count classes have no register yet today', $a['missing']), 'href' => auth()->user()->can('attendance.edit_locked') ? route('attendance.today') : null] : null,
                    $o['admissions']['toDecide'] > 0 ? ['icon' => 'inbox-stack', 'text' => trans_choice(':count application is waiting for a decision|:count applications are waiting for a decision', $o['admissions']['toDecide']), 'href' => auth()->user()->can('view-applications') ? route('admissions.applications') : null] : null,
                    $f && $f['checks'] > 0 ? ['icon' => 'shield-check', 'text' => trans_choice(':count online payment needs checking|:count online payments need checking', $f['checks']), 'href' => route('reports.paystack')] : null,
                ]));
            @endphp
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900 {{ $f ? 'lg:col-span-2' : '' }}" data-test="attention">
                <flux:heading>{{ __('Needs attention') }}</flux:heading>
                @if ($attention === [])
                    <p class="mt-3 flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400"><flux:icon.check-circle variant="mini" class="text-green-600" />{{ __('Nothing waiting. Registers are in and decisions are made.') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($attention as $item)
                            <li class="flex items-center gap-3 py-2.5 text-sm">
                                <flux:icon :name="$item['icon']" variant="mini" class="size-4 text-amber-600" />
                                <span class="flex-1 text-zinc-800 dark:text-zinc-200">{{ $item['text'] }}</span>
                                @if ($item['href'])<flux:link :href="$item['href']" wire:navigate class="text-sm">{{ __('Open') }}</flux:link>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    @endif
</div>
