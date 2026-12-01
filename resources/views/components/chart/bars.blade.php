@props([
    'rows' => [],          // list<array{label: string, value: int|float|null, href?: string, note?: string, tone?: string}>
    'format' => 'number',
    'max' => null,         // full width; the largest value when null (100 for rates)
    'name' => 'Value',     // the measure, for the table
    'caption' => '',
])
@php
    use App\Support\Analytics\Figure;
    $top = $max ?? max(1, (float) collect($rows)->max('value'));
@endphp
{{-- Horizontal bars: one hue (the measure), status colour only where a row says so (tone). --}}
<figure {{ $attributes->class(['viz text-zinc-800 dark:text-zinc-200']) }}>
    <ul class="flex flex-col gap-2.5">
        @foreach ($rows as $row)
            @php($width = $row['value'] === null ? 0 : max(0, min(100, $row['value'] * 100 / $top)))
            <li class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 text-sm sm:grid-cols-[minmax(0,12rem)_1fr_auto]">
                @if (! empty($row['href']))
                    <a href="{{ $row['href'] }}" wire:navigate class="truncate hover:underline">{{ $row['label'] }}</a>
                @else
                    <span class="truncate">{{ $row['label'] }}</span>
                @endif
                <span class="h-2 rounded-full" style="background: var(--viz-track)" title="{{ $row['label'] }}: {{ Figure::format($row['value'], $format) }}">
                    <span class="block h-2 rounded-full" style="width: {{ $width }}%; background: var(--{{ $row['tone'] ?? 'series-1' }})"></span>
                </span>
                <span class="text-right tabular-nums">
                    {{ Figure::format($row['value'], $format) }}
                    @if (! empty($row['note']))<span class="block text-xs text-zinc-500">{{ $row['note'] }}</span>@endif
                </span>
            </li>
        @endforeach
    </ul>
    <x-chart.table :caption="$caption" :labels="array_column($rows, 'label')" :series="[['name' => $name, 'values' => array_column($rows, 'value')]]" :format="$format" />
</figure>
