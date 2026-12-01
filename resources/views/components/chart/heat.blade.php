@props([
    'columns' => [],     // list<string>: column labels (weeks)
    'rows' => [],        // list<array{label: string, cells: list<int|float|null>, href?: string}>
    'steps' => [],       // list<array{from: float, tone: string, label: string, dark?: bool}>: highest first; a cell takes the first step it reaches
    'format' => 'percent',
    'caption' => '',
    'empty' => 'No register',
])
@php
    use App\Support\Analytics\Figure;
    $stepFor = function ($v) use ($steps) {
        foreach ($steps as $s) {
            if ($v >= $s['from']) {
                return $s;
            }
        }
        return end($steps) ?: null;
    };
@endphp
{{-- One hue, light to dark: the darker the cell, the further it is from where it should be. --}}
<figure {{ $attributes->class(['viz text-zinc-800 dark:text-zinc-200']) }}>
    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-600 dark:text-zinc-400">
        @foreach ($steps as $s)
            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm" style="background: var(--{{ $s['tone'] }})"></span>{{ $s['label'] }}</span>
        @endforeach
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm border border-dashed border-zinc-300 dark:border-zinc-600"></span>{{ $empty }}</span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full border-separate text-xs tabular-nums" style="border-spacing: 2px">
            @if ($caption)<caption class="sr-only">{{ $caption }}</caption>@endif
            <thead>
                <tr>
                    <th class="sticky left-0 z-10 bg-white pr-2 text-left font-medium text-zinc-500 dark:bg-zinc-900"></th>
                    @foreach ($columns as $c)<th class="px-1 pb-1 text-center font-normal whitespace-nowrap text-zinc-500">{{ $c }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <th class="sticky left-0 z-10 max-w-40 truncate bg-white pr-2 text-left font-medium whitespace-nowrap dark:bg-zinc-900">
                            @if (! empty($row['href']))<a href="{{ $row['href'] }}" wire:navigate class="hover:underline">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif
                        </th>
                        @foreach ($row['cells'] as $i => $v)
                            @if ($v === null)
                                <td class="h-8 min-w-12 rounded border border-dashed border-zinc-200 text-center text-zinc-300 dark:border-zinc-700 dark:text-zinc-600" title="{{ $row['label'] }}, {{ $columns[$i] ?? '' }}: {{ $empty }}">·</td>
                            @else
                                @php $s = $stepFor($v); @endphp
                                <td class="h-8 min-w-12 rounded text-center {{ ! empty($s['dark']) ? 'font-medium text-white' : 'text-zinc-800' }}" style="background: var(--{{ $s['tone'] ?? 'seq-100' }})"
                                    title="{{ $row['label'] }}, {{ $columns[$i] ?? '' }}: {{ Figure::format($v, $format) }}">{{ Figure::axis($v, $format) }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <x-chart.table :caption="$caption" :labels="array_column($rows, 'label')"
        :series="collect($columns)->map(fn ($c, $i) => ['name' => $c, 'values' => array_map(fn ($r) => $r['cells'][$i] ?? null, $rows)])->all()" :format="$format" />
</figure>
