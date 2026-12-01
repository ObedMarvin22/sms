@props([
    'icon' => 'chart-bar',
    'label' => '',
    'value' => '—',
    'sub' => null,          // a line under the value: "of 642 billed", "12 classes not taken"
    'delta' => null,        // "+1.4 pts on last week"
    'trend' => null,        // 'up' | 'down' | 'flat': the arrow beside the delta
    'good' => null,         // true: the change is good news; false: bad; null: neither
    'spark' => [],
    'sparkLabel' => '',
    'href' => null,
])
@php
    $tag = $href ? 'a' : 'div';
    $deltaClass = match ($good) {
        true => 'text-green-700 dark:text-green-400',
        false => 'text-red-700 dark:text-red-400',
        default => 'text-zinc-500',
    };
    $arrow = match ($trend) { 'up' => 'arrow-up-right', 'down' => 'arrow-down-right', default => 'arrow-right' };
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" wire:navigate @endif
    {{ $attributes->class([
        'group relative flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs transition dark:border-zinc-700/80 dark:bg-zinc-900',
        'hover:border-zinc-300 hover:shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent dark:hover:border-zinc-600' => $href,
    ]) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-2.5">
            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <flux:icon :name="$icon" variant="mini" class="size-4" />
            </span>
            <span class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ $label }}</span>
        </div>
        @if ($href)
            <flux:icon.chevron-right variant="micro" class="mt-1 size-4 text-zinc-300 transition group-hover:translate-x-0.5 group-hover:text-zinc-500 dark:text-zinc-600" />
        @endif
    </div>
    <div class="flex items-end justify-between gap-3">
        <div class="min-w-0">
            <p class="text-2xl font-semibold tracking-tight tabular-nums text-zinc-900 dark:text-white" data-test="kpi-value">{{ $value }}</p>
            @if ($sub)<p class="mt-0.5 text-xs text-pretty text-zinc-500">{{ $sub }}</p>@endif
        </div>
        <x-chart.spark :values="$spark" :label="$sparkLabel" class="mb-1 shrink-0" />
    </div>
    @if ($delta)
        <p class="flex items-center gap-1 text-xs font-medium {{ $deltaClass }}">
            <flux:icon :name="$arrow" variant="micro" class="size-3.5" />{{ $delta }}
        </p>
    @endif
</{{ $tag }}>
