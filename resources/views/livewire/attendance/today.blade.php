<div class="flex max-w-4xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __("Today's attendance") }}</flux:heading>
        <flux:text>{{ now()->format('l j F Y') }}</flux:text>
    </div>

    @if ($problem = $this->dayProblem())
        <flux:callout variant="secondary" icon="calendar-days"><flux:callout.text>{{ $problem }}</flux:callout.text></flux:callout>
    @else
        @php($rows = $this->rows())
        <flux:text data-test="taken-count">
            {{ __(':taken of :total registers taken', ['taken' => collect($rows)->whereNotNull('session')->count(), 'total' => count($rows)]) }}
        </flux:text>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Stream') }}</flux:table.column>
                <flux:table.column>{{ __('Register') }}</flux:table.column>
                <flux:table.column>{{ __('In school') }}</flux:table.column>
                <flux:table.column>{{ __('Absent') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($rows as $row)
                    <flux:table.row :key="'today-'.$row['stream']->id" data-test="today-row">
                        <flux:table.cell>{{ $row['stream']->full_name }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($row['session'])
                                <flux:badge size="sm" color="green">{{ __('Taken :time', ['time' => $row['session']->taken_at?->format('H:i')]) }}</flux:badge>
                                <flux:text size="sm" class="inline">{{ $row['session']->takenBy?->name }}</flux:text>
                            @else
                                <flux:badge size="sm" color="amber">{{ __('Not taken') }}</flux:badge>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $row['session'] ? $row['present'] : '—' }}</flux:table.cell>
                        <flux:table.cell>{{ $row['session'] ? $row['absent'] : '—' }}</flux:table.cell>
                        <flux:table.cell class="text-end">
                            <flux:link :href="route('attendance.register', ['stream' => $row['stream']->id, 'date' => now()->toDateString()])" wire:navigate>{{ __('Open') }}</flux:link>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        @php($reports = $this->reports())
        <section class="flex flex-col gap-2" data-test="parent-reports">
            <flux:heading size="lg">{{ __('Reported away by parents') }}</flux:heading>
            @forelse ($reports as $report)
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-zinc-100 py-2 dark:border-zinc-700" wire:key="report-{{ $report->id }}">
                    <div>
                        <span class="font-medium">{{ $report->student->full_name }}</span>
                        <flux:text size="sm" class="inline">{{ $report->student->currentEnrolment?->stream->full_name }}</flux:text>
                    </div>
                    <flux:text size="sm">
                        {{ $report->reason->label() }}@if ($report->note), {{ $report->note }}@endif.
                        {{ __('Told by :name', ['name' => $report->guardian->name]) }}{{ $report->starts_on->equalTo($report->ends_on) ? '' : ', '.__('away until :date', ['date' => $report->ends_on->format('D j M')]) }}.
                    </flux:text>
                </div>
            @empty
                <flux:text size="sm">{{ __('No parent has reported a child away today.') }}</flux:text>
            @endforelse
        </section>
    @endif
</div>
