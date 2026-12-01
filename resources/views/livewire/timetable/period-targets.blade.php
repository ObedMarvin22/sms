@php($summary = $this->summary)
<div class="flex max-w-3xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Periods a week') }}</flux:heading>
            <flux:text>{{ __('How many periods each subject gets in a week, for each class. The timetable builder counts what is still to place against these.') }}</flux:text>
        </div>
        <flux:button wire:click="fillDefaults" icon="sparkles" data-test="fill-defaults">{{ __('Fill in the usual numbers') }}</flux:button>
    </div>

    <flux:select wire:model.live="classId" :label="__('Class')" class="max-w-xs">
        @foreach ($this->classes as $class)
            <flux:select.option :value="$class->id">{{ $class->name }}</flux:select.option>
        @endforeach
    </flux:select>

    @if ($summary === null)
        <flux:text>{{ __('Add classes first.') }}</flux:text>
    @elseif ($summary['rows'] === [])
        <flux:callout icon="book-open"><flux:callout.text>{{ __('This class has no subjects yet. Choose them under Class subjects.') }}</flux:callout.text></flux:callout>
    @else
        <form wire:submit="save" class="flex flex-col gap-4">
            <div class="flex flex-col">
                @foreach ($summary['rows'] as $row)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 py-2 dark:border-zinc-800" wire:key="target-{{ $row['subject']->id }}" data-test="target-row">
                        <div class="min-w-0">
                            <div class="font-medium">{{ $row['subject']->name }}</div>
                            @if ($row['missing'] !== [])
                                <flux:text size="sm" class="text-amber-700 dark:text-amber-400" data-test="missing-teacher">
                                    {{ __('No teacher for :streams yet', ['streams' => implode(', ', $row['missing'])]) }}
                                </flux:text>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <flux:input size="sm" class="w-20" type="number" min="0" max="15" wire:model="periods.{{ $row['subject']->id }}" :aria-label="__('Periods a week for :subject', ['subject' => $row['subject']->name])" />
                            <flux:text size="sm" class="w-14">{{ __('a week') }}</flux:text>
                        </div>
                        <flux:error name="periods.{{ $row['subject']->id }}" class="w-full" />
                    </div>
                @endforeach
                <flux:error name="periods" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:text data-test="target-total">
                    @if ($summary['capacity'] === null)
                        {{ trans_choice(':count period a week in all. Set up the school day under Bell schedules to compare it with the week.|:count periods a week in all. Set up the school day under Bell schedules to compare it with the week.', $summary['total']) }}
                    @elseif ($summary['electives'])
                        {{ __(':total periods in all; the week has :capacity lessons. Electives share periods in blocks, so the total can be higher.', ['total' => $summary['total'], 'capacity' => $summary['capacity']]) }}
                    @elseif ($summary['total'] > $summary['capacity'])
                        <span class="font-medium text-red-600 dark:text-red-400">{{ __(':total periods, but the week has only :capacity lessons. Lower some numbers.', ['total' => $summary['total'], 'capacity' => $summary['capacity']]) }}</span>
                    @else
                        {{ __(':total of the week\'s :capacity lessons.', ['total' => $summary['total'], 'capacity' => $summary['capacity']]) }}
                    @endif
                </flux:text>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    @endif
</div>
