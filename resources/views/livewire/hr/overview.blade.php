@php use App\Support\Analytics\Figure; @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="hr-overview">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('HR overview') }}</flux:heading>
            <flux:text>{{ __('Who works here, dates coming up, leave and sign-ins.') }}</flux:text>
        </div>
        @if ($this->canManage())
            <flux:button icon="arrow-down-tray" :href="route('hr.staff-list')">{{ __('Staff list (Excel)') }}</flux:button>
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="kpis">
        <x-analytics.kpi icon="users" :label="__('Staff working here')" :value="Figure::format($headcount['total'])"
            :sub="collect($headcount['kinds'])->map(fn ($k) => $k['count'].' '.mb_strtolower($k['label']))->join(', ')" :href="auth()->user()->can('staff.manage') ? route('staff.index') : null" />
        <x-analytics.kpi icon="finger-print" :label="__('Signed in today')" :value="Figure::format($signIns['today'])"
            :sub="$signIns['onTime'] === null ? __('No sign-ins yet') : __(':rate on time over the last 30 days', ['rate' => Figure::format($signIns['onTime'], 'percent')])" :href="route('hr.staff-today')" />
        <x-analytics.kpi icon="sun" :label="__('On leave today')" :value="Figure::format($leave['awayToday'])" :href="route('hr.leave', ['tab' => 'away'])" />
        <x-analytics.kpi icon="inbox" :label="__('Leave waiting')" :value="Figure::format($leave['waiting'])" :sub="__('Waiting for a decision')" :href="route('hr.leave')" />
    </div>

    <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900" data-test="coming-up">
        <div class="p-4 pb-2">
            <flux:heading>{{ __('Coming up') }}</flux:heading>
            <flux:text size="sm">{{ __('Contracts, probations and documents ending in the next 60 days, or ended and not yet dealt with.') }}</flux:text>
        </div>
        @if ($comingUp === [])
            <p class="flex items-center gap-2 px-4 pb-5 pt-1 text-sm text-zinc-600 dark:text-zinc-400"><flux:icon.check-circle variant="mini" class="text-green-600" />{{ __('Nothing ending in the next 60 days.') }}</p>
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($comingUp as $item)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-2.5">
                        <flux:icon :name="$item['past'] ? 'exclamation-triangle' : 'calendar'" variant="mini" @class(['size-4', 'text-red-600' => $item['past'], 'text-amber-600' => ! $item['past'] && $item['on']->lte(today()->addDays(30)), 'text-zinc-400' => ! $item['past'] && $item['on']->gt(today()->addDays(30))]) />
                        <a href="{{ route('staff.file', $item['staff']->id) }}" wire:navigate class="flex-1 text-sm font-medium text-zinc-900 hover:underline dark:text-zinc-100">{{ $item['staff']->full_name }}</a>
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $item['what'] }}</span>
                        <span @class(['w-28 text-right text-sm tabular-nums', 'font-medium text-red-700 dark:text-red-400' => $item['past'], 'text-zinc-700 dark:text-zinc-300' => ! $item['past']])>{{ $item['on']->format('j M Y') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="departments">
            <flux:heading>{{ __('By department') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('Staff working here now.') }}</flux:text>
            @if ($headcount['departments'] === [])
                <flux:text>{{ __('No staff yet.') }}</flux:text>
            @else
                <x-chart.bars :name="__('Staff')" :caption="__('Staff by department')" :rows="array_map(fn ($d) => ['label' => $d['label'], 'value' => $d['count']], $headcount['departments'])" />
            @endif
        </section>
        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="leave-taken">
            <flux:heading>{{ __('Leave taken this year') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('Days of approved leave this academic year, by kind.') }}</flux:text>
            @if ($leave['byType'] === [])
                <flux:text>{{ __('No leave taken yet this year.') }}</flux:text>
            @else
                <x-chart.bars :name="__('Days')" :caption="__('Leave taken by kind')" :rows="array_map(fn ($l) => ['label' => $l['label'], 'value' => $l['days']], $leave['byType'])" />
            @endif
        </section>
    </div>
</div>
