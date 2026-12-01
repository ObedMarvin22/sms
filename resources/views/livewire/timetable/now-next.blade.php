<div>
    @if ($d = $this->day)
        <section class="flex flex-col gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="now-next">
            <div class="flex items-center justify-between gap-3">
                <flux:heading size="lg">{{ __('Your lessons today') }}</flux:heading>
                <flux:link :href="route('timetable.view')" wire:navigate class="text-sm">{{ __('Whole week') }}</flux:link>
            </div>
            @if ($d['today'] === [])
                <flux:text>{{ __('No lessons today.') }}</flux:text>
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach (['now' => __('Now'), 'next' => __('Next')] as $key => $label)
                        <div @class(['rounded-lg p-3', 'bg-accent/10' => $key === 'now' && $d['now'], 'bg-zinc-50 dark:bg-zinc-800/60' => ! ($key === 'now' && $d['now'])]) data-test="lesson-{{ $key }}">
                            <flux:text size="sm">{{ $label }}</flux:text>
                            @if ($lesson = $d[$key])
                                <div class="font-medium">{{ $lesson->subject->name }}, {{ $lesson->stream->full_name }}</div>
                                <flux:text size="sm" class="tabular-nums">{{ $lesson->period->times() }}@if ($lesson->venue) · {{ $lesson->venue }}@endif</flux:text>
                            @else
                                <div class="text-zinc-500">{{ $key === 'now' ? __('Free') : __('Nothing more today') }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-500">
                    @foreach ($d['today'] as $lesson)
                        <span class="tabular-nums">{{ substr($lesson->period->starts_at, 0, 5) }} {{ $lesson->stream->full_name }}</span>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>
