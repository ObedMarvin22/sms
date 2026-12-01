@php($d = $this->data)
<section class="flex flex-col gap-4" data-test="finance-summary">
    <div class="flex items-center justify-between gap-3">
        <flux:heading size="lg">{{ __('Fees') }}</flux:heading>
        <flux:link :href="route('reports.collections')" wire:navigate class="text-sm">{{ __('All reports') }}</flux:link>
    </div>

    @if ($d['checks'] > 0)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>{{ trans_choice(':count online payment needs checking.|:count online payments need checking.', $d['checks']) }}</flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" :href="route('reports.paystack')" wire:navigate>{{ __('Open Paystack checks') }}</flux:button></x-slot>
        </flux:callout>
    @endif

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('reports.collections', ['from' => today()->toDateString(), 'to' => today()->toDateString()]) }}" wire:navigate class="rounded-xl border border-zinc-200 p-4 transition hover:border-zinc-300 dark:border-zinc-700" data-test="kpi-today">
            <flux:text size="sm">{{ __('Collected today') }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums">{{ $d['today']->format() }}</div>
        </a>
        <a href="{{ route('reports.collections') }}" wire:navigate class="rounded-xl border border-zinc-200 p-4 transition hover:border-zinc-300 dark:border-zinc-700" data-test="kpi-term">
            <flux:text size="sm">{{ $d['termName'] ? __('Collected this term (:term)', ['term' => $d['termName']]) : __('Collected this term') }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums">{{ $d['term']->format() }}</div>
        </a>
        <a href="{{ route('reports.debtors') }}" wire:navigate class="rounded-xl border border-zinc-200 p-4 transition hover:border-zinc-300 dark:border-zinc-700" data-test="kpi-owing">
            <flux:text size="sm">{{ __('Owed to the school') }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums">{{ $d['owing']->format() }}</div>
            <flux:text size="sm">{{ trans_choice(':count student|:count students', $d['debtors']) }}</flux:text>
        </a>
        <a href="{{ route('reports.billing') }}" wire:navigate class="rounded-xl border border-zinc-200 p-4 transition hover:border-zinc-300 dark:border-zinc-700" data-test="kpi-rate">
            <flux:text size="sm">{{ __('This term\'s fees collected') }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums">{{ $d['rate'] === null ? '—' : number_format($d['rate'], 1).'%' }}</div>
            @if ($d['rate'] !== null)
                <div class="mt-2 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800"><div class="h-1.5 rounded-full bg-accent" style="width: {{ min(100, $d['rate']) }}%"></div></div>
            @endif
        </a>
    </div>

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        {{-- Collections per week --}}
        @php($max = max(1, ...array_map(fn ($w) => $w['total']->pesewas, $d['weeks'])))
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text size="sm" class="mb-3">{{ __('Collected per week, last :n weeks', ['n' => count($d['weeks'])]) }}</flux:text>
            <div class="flex h-36 items-end gap-2" role="img" aria-label="{{ __('Collections per week') }}" data-test="weekly-chart">
                @foreach ($d['weeks'] as $week)
                    <div class="flex h-full flex-1 flex-col justify-end gap-1" title="{{ __('Week of :date: :amount', ['date' => $week['start']->format('j M'), 'amount' => $week['total']->format()]) }}">
                        <div class="rounded-t bg-accent/80" style="height: {{ $week['total']->pesewas > 0 ? max(3, round($week['total']->pesewas / $max * 100)) : 0 }}%"></div>
                        <span class="text-center text-[10px] text-zinc-500">{{ $week['start']->format('j M') }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Classes owing most --}}
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text size="sm" class="mb-2">{{ __('Classes owing most') }}</flux:text>
            @forelse ($d['topClasses'] as $class)
                <div class="flex items-center justify-between gap-3 py-1 text-sm">
                    <span>{{ $class['class'] }} <span class="text-zinc-500">{{ trans_choice('(:count student)|(:count students)', $class['students']) }}</span></span>
                    <span class="font-medium tabular-nums">{{ $class['owing']->format() }}</span>
                </div>
            @empty
                <flux:text size="sm">{{ __('Nobody owes anything.') }}</flux:text>
            @endforelse
        </div>
    </div>
</section>
