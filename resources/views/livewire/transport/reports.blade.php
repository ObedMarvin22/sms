@php use App\Support\Analytics\Figure; @endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="transport-reports">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Transport reports') }}</flux:heading>
            <flux:text>{{ __('Who rides, every trip, and every hand-over at a stop. Download any report as Excel or PDF.') }}</flux:text>
        </div>
        @if ($table)
            <div class="flex gap-2">
                <flux:button size="sm" icon="table-cells" :href="$this->exportUrl('xlsx')">{{ __('Excel') }}</flux:button>
                <flux:button size="sm" icon="document-arrow-down" :href="$this->exportUrl('pdf')">{{ __('PDF') }}</flux:button>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="figures">
        <x-analytics.kpi icon="user-group" :label="__('Riders')" :value="Figure::format($figures['riders'])" :sub="trans_choice(':count route running|:count routes running', count($figures['routes']))" />
        <x-analytics.kpi icon="truck" :label="__('Seats filled')" :value="Figure::format($figures['filled'], 'percent')" :sub="__('on the fuller trip, of :n seats', ['n' => $figures['seats']])" />
        <x-analytics.kpi icon="map-pin" :label="__('Trips in the period')" :value="Figure::format($figures['trips'])" :sub="__(':n rides marked', ['n' => $figures['rode']])" />
        <x-analytics.kpi icon="arrow-uturn-left" :label="__('Back to school')" :value="Figure::format($figures['back'])" :sub="__('nobody approved at the stop')" :good="$figures['back'] === 0 ? null : false" />
    </div>

    @if (count($figures['routes']) > 0)
        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900">
            <flux:heading>{{ __('Seats filled by route') }}</flux:heading>
            <flux:text size="sm" class="mb-4">{{ __('The fuller of the two trips, against the bus\'s seats.') }}</flux:text>
            <x-chart.bars format="percent" :max="100" :name="__('Seats filled')" :caption="__('Seats filled by route')" :rows="$figures['routes']" />
        </section>
    @endif

    <div class="flex flex-wrap items-end gap-3">
        <div class="grid grid-cols-3 gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="{{ __('Report') }}">
            @foreach (\App\Livewire\Transport\Reports::REPORTS as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $report === $key ? 'true' : 'false' }}" wire:click="$set('report', '{{ $key }}')"
                    @class(['rounded-md px-3 py-1.5 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-zinc-900 dark:focus-visible:outline-zinc-100',
                        'bg-white text-zinc-900 shadow-sm dark:bg-zinc-700 dark:text-white' => $report === $key,
                        'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $report !== $key])>{{ __($label) }}</button>
            @endforeach
        </div>
        @if ($report !== 'handovers')
            <flux:select wire:model.live="route" size="sm" class="max-w-56" :aria-label="__('Route')">
                <flux:select.option value="">{{ __('All routes') }}</flux:select.option>
                @foreach ($this->routes() as $r)<flux:select.option :value="$r->id">{{ $r->name }}</flux:select.option>@endforeach
            </flux:select>
        @endif
        @if ($report !== 'riders')
            <flux:input type="date" size="sm" wire:model.live="from" :aria-label="__('From')" class="max-w-40" />
            <span class="pb-1.5 text-sm text-zinc-500">{{ __('to') }}</span>
            <flux:input type="date" size="sm" wire:model.live="to" :aria-label="__('To')" class="max-w-40" />
        @endif
    </div>
    <flux:error name="from" />

    @if ($table)
        @php $sections = $table->sections(); @endphp
        @if ($sections === [])
            <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-10 text-center dark:border-zinc-700"><flux:text>{{ __('No routes running yet.') }}</flux:text></div>
        @endif
        @foreach ($sections as $i => $section)
            <section wire:key="section-{{ $report }}-{{ $i }}" data-test="report-section">
                <flux:heading class="mb-2">{{ $section['title'] }} <span class="ms-1 text-sm font-normal text-zinc-500">{{ trans_choice(':count row|:count rows', count($section['rows'])) }}</span></flux:heading>
                @if ($section['rows'] === [])
                    <flux:text size="sm">{{ __('Nothing in this period.') }}</flux:text>
                @else
                    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700/80 dark:bg-zinc-900">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-zinc-200 text-xs text-zinc-500 dark:border-zinc-700/80">
                                    @foreach ($section['columns'] as $c => $col)<th scope="col" @class(['whitespace-nowrap px-3 py-2 font-medium', 'text-end' => in_array($c, $section['right'], true), 'text-start' => ! in_array($c, $section['right'], true)])>{{ $col }}</th>@endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-100 text-zinc-800 dark:divide-zinc-800 dark:text-zinc-200">
                                @foreach ($section['rows'] as $row)
                                    <tr>@foreach ($row as $c => $cell)<td @class(['px-3 py-2', 'text-end tabular-nums' => in_array($c, $section['right'], true)])>{{ $cell }}</td>@endforeach</tr>
                                @endforeach
                            </tbody>
                            @if ($section['totals'])
                                <tfoot><tr class="border-t border-zinc-200 font-medium text-zinc-900 dark:border-zinc-700/80 dark:text-zinc-100">@foreach ($section['totals'] as $c => $cell)<td @class(['px-3 py-2', 'text-end tabular-nums' => in_array($c, $section['right'], true)])>{{ $cell }}</td>@endforeach</tr></tfoot>
                            @endif
                        </table>
                    </div>
                @endif
            </section>
        @endforeach
    @endif
</div>
