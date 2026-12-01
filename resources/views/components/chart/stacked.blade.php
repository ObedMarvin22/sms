@props([
    'keys' => [],          // list<array{name: string, tone: string}>: the parts, in order, e.g. grades A–F or 0–30 days
    'rows' => [],          // list<array{label: string, parts: list<int|float>, href?: string}>
    'format' => 'number',
    'caption' => '',
    'share' => true,       // each row as shares of its total (100% bars); false: lengths against the largest total
])
@php
    use App\Support\Analytics\Figure;
    $largest = max(1, (float) collect($rows)->map(fn ($r) => array_sum($r['parts']))->max());
@endphp
<figure {{ $attributes->class(['viz text-zinc-800 dark:text-zinc-200']) }}>
    <div class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-600 dark:text-zinc-400">
        @foreach ($keys as $key)
            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--{{ $key['tone'] }})"></span>{{ $key['name'] }}</span>
        @endforeach
    </div>
    <ul class="flex flex-col gap-2.5">
        @foreach ($rows as $row)
            @php($total = array_sum($row['parts']))
            <li class="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3 text-sm sm:grid-cols-[minmax(0,12rem)_1fr_auto]">
                @if (! empty($row['href']))
                    <a href="{{ $row['href'] }}" wire:navigate class="truncate hover:underline">{{ $row['label'] }}</a>
                @else
                    <span class="truncate">{{ $row['label'] }}</span>
                @endif
                <span class="flex h-3 gap-0.5 overflow-hidden rounded-full" style="{{ $share ? '' : 'width: '.($total * 100 / $largest).'%' }}">
                    @foreach ($row['parts'] as $k => $part)
                        @if ($part > 0)
                            <span class="h-full first:rounded-l-full last:rounded-r-full" style="flex: {{ $part }} 0 0; background: var(--{{ $keys[$k]['tone'] ?? 'series-1' }})"
                                title="{{ $keys[$k]['name'] ?? '' }}: {{ Figure::format($part, $format) }}{{ $share && $total > 0 ? ' ('.Figure::format(Figure::rate($part, $total), 'percent').')' : '' }}"></span>
                        @endif
                    @endforeach
                </span>
                <span class="text-right tabular-nums">{{ Figure::format($total, $format) }}</span>
            </li>
        @endforeach
    </ul>
    <x-chart.table :caption="$caption" :labels="array_column($rows, 'label')"
        :series="collect($keys)->map(fn ($key, $k) => ['name' => $key['name'], 'values' => array_map(fn ($r) => $r['parts'][$k] ?? 0, $rows)])->all()" :format="$format" />
</figure>
