@php($days = \App\Models\TimetableLesson::DAYS)
@php($today = now()->isWeekday() ? now()->dayOfWeekIso : null)
<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Timetable') }}</flux:heading>
            <flux:text>
                @if ($this->timetable)
                    {{ $this->timetable->term->name }}
                    @unless ($this->timetable->isPublished()) · <span class="font-medium text-amber-700 dark:text-amber-400">{{ __('draft: teachers and parents cannot see it yet') }}</span>@endunless
                @endif
            </flux:text>
        </div>
        @if ($this->timetable && $this->canManage())
            <flux:button icon="arrow-down-tray" :href="route('timetable.pdf.school')" data-test="school-pdf">{{ __('Whole school (PDF)') }}</flux:button>
        @endif
    </div>

    <flux:radio.group wire:model.live="show" variant="segmented" class="max-w-md">
        @if ($this->me)<flux:radio value="mine" :label="__('My timetable')" />@endif
        <flux:radio value="class" :label="__('A class')" />
        @if ($this->canManage())<flux:radio value="teacher" :label="__('A teacher')" />@endif
    </flux:radio.group>

    @if (! $this->timetable)
        <flux:callout icon="calendar-days" data-test="not-published">
            <flux:callout.text>{{ __('This term\'s timetable is not published yet. You will see it here once the head publishes it.') }}</flux:callout.text>
        </flux:callout>
    @elseif ($show === 'class')
        <div class="flex flex-wrap items-end gap-3">
            <flux:select wire:model.live="streamId" :label="__('Class')" class="w-48">
                @foreach ($this->streams as $stream)
                    <flux:select.option :value="$stream->id">{{ $stream->full_name }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($streamId !== '')
                <flux:button size="sm" icon="arrow-down-tray" :href="route('timetable.pdf.class', ['stream' => $streamId])">{{ __('PDF') }}</flux:button>
            @endif
        </div>

        @if ($this->classWeek === null)
            <flux:text>{{ __('You do not teach any class yet.') }}</flux:text>
        @elseif ($this->classWeek->rows->isEmpty())
            <flux:text>{{ __('This class has no school day set up yet.') }}</flux:text>
        @else
            <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="w-full min-w-[44rem] border-collapse text-sm" data-test="class-week">
                    <thead>
                        <tr class="bg-zinc-50 dark:bg-zinc-800/60">
                            <th class="w-28 px-3 py-2 text-start font-medium text-zinc-500">{{ __('Time') }}</th>
                            @foreach ($days as $day => $name)
                                <th @class(['px-2 py-2 text-start font-medium', 'text-accent' => $day === $today])>{{ $name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->classWeek->rows as $row)
                            @if ($row->kind !== \App\Enums\PeriodKind::Lesson)
                                <tr class="bg-zinc-50/70 dark:bg-zinc-800/30" wire:key="v-row-{{ $row->id }}">
                                    <td class="px-3 py-1 text-xs text-zinc-500 tabular-nums">{{ $row->times() }}</td>
                                    <td colspan="5" class="px-2 py-1 text-center text-xs text-zinc-500">{{ $row->label }}</td>
                                </tr>
                            @else
                                <tr class="border-t border-zinc-100 dark:border-zinc-800" wire:key="v-row-{{ $row->id }}">
                                    <td class="px-3 py-2 align-top"><div class="font-medium">{{ $row->label }}</div><div class="text-xs text-zinc-500 tabular-nums">{{ $row->times() }}</div></td>
                                    @foreach ($days as $day => $name)
                                        <td @class(['p-1 align-top', 'bg-accent/5' => $day === $today])>
                                            @foreach ($this->classWeek->cells[$day][$row->id] ?? [] as $lesson)
                                                <div class="mb-1 rounded-md bg-zinc-100 px-2 py-1 last:mb-0 dark:bg-zinc-800">
                                                    <div class="truncate font-medium">{{ $lesson['subject']->name }}</div>
                                                    <div class="truncate text-xs text-zinc-500">{{ $lesson['teacher']?->full_name ?? '—' }}@if ($lesson['venue']) · {{ $lesson['venue'] }}@endif</div>
                                                </div>
                                            @endforeach
                                        </td>
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        @if ($show === 'teacher')
            <div class="flex flex-wrap items-end gap-3">
                <flux:select wire:model.live="teacherId" :label="__('Teacher')" class="w-64">
                    @foreach ($this->teachers as $teacher)
                        <flux:select.option :value="$teacher->id">{{ $teacher->full_name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
        @endif

        @if ($week = $this->teacherWeek)
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:text data-test="teacher-count">{{ trans_choice(':name: :count lesson a week|:name: :count lessons a week', $week->count(), ['name' => $week->teacher->full_name]) }}</flux:text>
                <flux:button size="sm" icon="arrow-down-tray" :href="route('timetable.pdf.teacher', ['staff' => $week->teacher->id])">{{ __('PDF') }}</flux:button>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" data-test="teacher-week">
                @foreach ($days as $day => $name)
                    <section @class(['rounded-xl border p-3', 'border-accent' => $day === $today, 'border-zinc-200 dark:border-zinc-700' => $day !== $today])>
                        <flux:heading size="sm" class="mb-2">{{ $name }}@if ($day === $today) <span class="text-accent">· {{ __('today') }}</span>@endif</flux:heading>
                        @forelse ($week->days[$day] as $lesson)
                            <div class="flex gap-3 border-b border-zinc-100 py-1.5 text-sm last:border-0 dark:border-zinc-800">
                                <span class="w-12 shrink-0 text-xs text-zinc-500 tabular-nums">{{ substr($lesson->period->starts_at, 0, 5) }}</span>
                                <span class="min-w-0"><span class="block truncate font-medium">{{ $lesson->subject->name }}</span><span class="block truncate text-xs text-zinc-500">{{ $lesson->stream->full_name }}@if ($lesson->venue) · {{ $lesson->venue }}@endif</span></span>
                            </div>
                        @empty
                            <flux:text size="sm">{{ __('No lessons') }}</flux:text>
                        @endforelse
                    </section>
                @endforeach
            </div>
        @else
            <flux:text>{{ __('No teacher to show.') }}</flux:text>
        @endif
    @endif
</div>
