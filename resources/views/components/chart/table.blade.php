@props(['caption' => '', 'labels' => [], 'series' => [], 'format' => 'number'])
{{-- Every chart's figures as a plain table: for screen readers, and for anyone who wants the numbers. --}}
<details class="mt-2 text-xs">
    <summary class="cursor-pointer text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-200">{{ __('Show as table') }}</summary>
    <div class="mt-2 overflow-x-auto">
        <table class="w-full text-left tabular-nums">
            @if ($caption)<caption class="sr-only">{{ $caption }}</caption>@endif
            <thead class="text-zinc-500">
                <tr>
                    <th class="py-1 pr-3 font-medium"></th>
                    @foreach ($series as $s)<th class="py-1 pr-3 text-right font-medium">{{ $s['name'] }}</th>@endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($labels as $i => $label)
                    <tr>
                        <th class="py-1 pr-3 font-normal">{{ $label }}</th>
                        @foreach ($series as $s)<td class="py-1 pr-3 text-right">{{ \App\Support\Analytics\Figure::format($s['values'][$i] ?? null, $format) }}</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
