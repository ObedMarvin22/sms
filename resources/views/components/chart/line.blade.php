@props([
    'labels' => [],          // list<string>: one per point, e.g. "w/c 7 Sep"
    'series' => [],          // list<array{name: string, values: list<int|float|null>}>; up to 3, colour by slot
    'format' => 'number',    // App\Support\Analytics\Figure format
    'max' => null,           // top of the axis (100 for percentages); a round number above the data when null
    'min' => 0,              // bottom of the axis; 'auto' starts just below the lowest value (rates that sit near 100%)
    'height' => 'h-48',
    'caption' => '',         // what the chart shows, for screen readers and the table
])
@php
    use App\Support\Analytics\Figure;
    $all = collect($series)->flatMap(fn ($s) => $s['values'])->filter(fn ($v) => $v !== null);
    $top = $max ?? Figure::niceCeiling((float) ($all->max() ?? 0));
    $lo = 0;
    if ($min === 'auto' && $all->isNotEmpty()) {
        $low = (float) $all->min();
        $unit = 10 ** ceil(log10(max(1, $top - $low))); // 92–100 steps by 10: the axis starts at 90
        $lo = max(0, floor(($low - ($top - $low) * 0.25) / $unit) * $unit);
        $lo = min($lo, floor($top * 0.9)); // never so close that noise looks like a swing
    } elseif (is_numeric($min)) {
        $lo = (float) $min;
    }
    $n = count($labels);
    $x = fn (int $i) => $n <= 1 ? 50 : $i * 100 / ($n - 1);
    $y = fn ($v) => 100 - max(0, min(100, ($v - $lo) * 100 / max(1e-9, $top - $lo)));
    $ticks = [$lo, ($lo + $top) / 2, $top];
    // Points with a gap where a value is missing (a week with no register is not a zero).
    $paths = collect($series)->map(function ($s) use ($x, $y) {
        $d = '';
        $pen = false;
        foreach ($s['values'] as $i => $v) {
            if ($v === null) { $pen = false; continue; }
            $d .= ($pen ? ' L ' : ' M ').round($x($i), 3).' '.round($y($v), 3);
            $pen = true;
        }
        return trim($d);
    });
    $step = max(1, (int) ceil($n / 6)); // at most about six x labels
    $tips = collect(range(0, max(0, $n - 1)))->map(fn ($i) => [
        'label' => $labels[$i] ?? '',
        'rows' => collect($series)->map(fn ($s) => ['name' => $s['name'], 'value' => Figure::format($s['values'][$i] ?? null, $format)])->all(),
    ])->all();
@endphp
<figure {{ $attributes->class(['viz text-zinc-800 dark:text-zinc-200']) }} x-data="{ i: null, tips: @js($tips) }">
    @if (count($series) > 1)
        <div class="mb-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-600 dark:text-zinc-400" aria-hidden="true">
            @foreach ($series as $k => $s)
                <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-4 rounded-full" style="background: var(--series-{{ $k + 1 }})"></span>{{ $s['name'] }}</span>
            @endforeach
        </div>
    @endif
    <div class="flex gap-2">
        {{-- y axis labels --}}
        <div class="relative {{ $height }} w-12 shrink-0 text-right text-[11px] tabular-nums text-zinc-500" aria-hidden="true">
            @foreach ($ticks as $t)
                <span class="absolute right-0 -translate-y-1/2" style="top: {{ $y($t) }}%">{{ Figure::axis($t, $format) }}</span>
            @endforeach
        </div>
        <div class="relative {{ $height }} min-w-0 flex-1">
            @foreach ($ticks as $t)
                <div class="absolute inset-x-0 border-t" style="top: {{ $y($t) }}%; border-color: var(--viz-grid)" aria-hidden="true"></div>
            @endforeach
            <svg class="absolute inset-0 h-full w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                @foreach ($paths as $k => $d)
                    @if ($d !== '')
                        <path d="{{ $d }}" fill="none" stroke="var(--series-{{ $k + 1 }})" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                    @endif
                @endforeach
            </svg>
            {{-- crosshair and markers for the point under the pointer or keyboard focus --}}
            <template x-if="i !== null">
                <div class="pointer-events-none absolute inset-y-0 w-px bg-zinc-400/60" :style="`left: ${ {{ $n <= 1 ? 50 : 'i * 100 / '.($n - 1) }} }%`"></div>
            </template>
            @foreach ($series as $k => $s)
                @foreach ($s['values'] as $i => $v)
                    @if ($v !== null)
                        <span x-show="i === {{ $i }}" x-cloak class="pointer-events-none absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2" style="left: {{ $x($i) }}%; top: {{ $y($v) }}%; background: var(--series-{{ $k + 1 }}); --tw-ring-color: var(--viz-surface)"></span>
                    @endif
                @endforeach
            @endforeach
            {{-- hit targets: one column per point, wider than the mark --}}
            <div class="absolute inset-0 flex" @mouseleave="i = null">
                @foreach ($labels as $i => $label)
                    <div class="h-full flex-1 focus:outline-none focus-visible:bg-zinc-500/10" tabindex="0" @mouseenter="i = {{ $i }}" @focus="i = {{ $i }}" @blur="i = null"
                        aria-label="{{ $label }}: {{ collect($series)->map(fn ($s) => $s['name'].' '.Figure::format($s['values'][$i] ?? null, $format))->join(', ') }}"></div>
                @endforeach
            </div>
            <template x-if="i !== null">
                <div class="pointer-events-none absolute top-0 z-10 min-w-32 rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                    :style="i > {{ $n / 2 }} ? `right: ${100 - i * 100 / {{ max(1, $n - 1) }} + 2}%` : `left: ${i * 100 / {{ max(1, $n - 1) }} + 2}%`">
                    <p class="font-medium text-zinc-800 dark:text-zinc-100" x-text="tips[i].label"></p>
                    <template x-for="(row, k) in tips[i].rows" :key="k">
                        <p class="flex justify-between gap-3 tabular-nums text-zinc-600 dark:text-zinc-300"><span x-text="row.name"></span><span class="font-medium" x-text="row.value"></span></p>
                    </template>
                </div>
            </template>
        </div>
    </div>
    <div class="ml-14 mt-1 flex text-[11px] text-zinc-500" aria-hidden="true">
        @foreach ($labels as $i => $label)
            <span class="flex-1 truncate {{ $i === $n - 1 && $n > 1 ? 'text-right' : '' }}">{{ $i % $step === 0 || $i === $n - 1 ? $label : '' }}</span>
        @endforeach
    </div>
    <x-chart.table :caption="$caption" :labels="$labels" :series="$series" :format="$format" />
</figure>
