@php($week = $this->week)
@php($days = \App\Models\TimetableLesson::DAYS)
<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Build the timetable') }}</flux:heading>
            <flux:text>{{ __('Choose a subject, then click the periods to put it in. A period where its teacher is teaching another class is greyed out.') }}</flux:text>
        </div>
        @if ($this->timetable)
            <div class="flex items-center gap-2">
                <flux:badge :color="$this->timetable->isPublished() ? 'green' : 'zinc'" data-test="timetable-status">
                    {{ $this->timetable->isPublished() ? __('Published') : __('Draft') }}
                </flux:badge>
                @unless ($this->timetable->isPublished())
                    <flux:button variant="primary" icon="megaphone" wire:click="publish" wire:confirm="{{ __('Publish :term\'s timetable? Teachers and parents will see it, and every change after this is logged.', ['term' => $this->timetable->term->name]) }}" data-test="publish">{{ __('Publish') }}</flux:button>
                @endunless
            </div>
        @endif
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <flux:select wire:model.live="termId" :label="__('Term')" class="w-48">
            @foreach ($this->terms as $term)
                <flux:select.option :value="$term->id">{{ $term->name }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="streamId" :label="__('Class')" class="w-48">
            @foreach ($this->streams as $stream)
                <flux:select.option :value="$stream->id">{{ $stream->full_name }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($this->currentStream && $week && collect($week->cells)->isNotEmpty())
            <flux:button size="sm" variant="ghost" wire:click="clearStream" wire:confirm="{{ __('Remove every lesson from :stream\'s week?', ['stream' => $this->currentStream->full_name]) }}">{{ __('Clear this class') }}</flux:button>
        @endif
    </div>

    @if ($this->clashes !== [])
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="clashes">
            <flux:callout.heading>{{ trans_choice(':count teacher clash|:count teacher clashes', count($this->clashes)) }}</flux:callout.heading>
            <flux:callout.text>
                <ul class="list-disc ps-4">
                    @foreach (array_slice($this->clashes, 0, 8) as $clash)
                        <li>{{ __(':teacher on :day: :a (:sa) and :b (:sb) at the same time', [
                            'teacher' => $clash['teacher']->full_name, 'day' => $days[$clash['weekday']],
                            'a' => $clash['first']->subject->name, 'sa' => $clash['first']->stream->full_name,
                            'b' => $clash['second']->subject->name, 'sb' => $clash['second']->stream->full_name,
                        ]) }}</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    @if (! $this->timetable || ! $this->currentStream)
        <flux:text>{{ __('Set up the academic year and classes first.') }}</flux:text>
    @elseif ($week->rows->isEmpty())
        <flux:callout icon="clock">
            <flux:callout.text>{{ __(':class has no school day yet. Set one up under Bell schedules.', ['class' => $this->currentStream->schoolClass->name]) }}</flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" :href="route('timetable.bell-schedules')" wire:navigate>{{ __('Bell schedules') }}</flux:button></x-slot>
        </flux:callout>
    @else
        @if (collect($week->cells)->isEmpty() && $this->copyableTerms()->isNotEmpty())
            <div class="flex flex-wrap items-end gap-2 rounded-xl border border-dashed border-zinc-300 p-3 dark:border-zinc-600" data-test="copy-term">
                <flux:select wire:model="copyFromId" :label="__('Start from another term\'s timetable')" class="w-56">
                    <flux:select.option value="">{{ __('Choose a term') }}</flux:select.option>
                    @foreach ($this->copyableTerms() as $term)
                        <flux:select.option :value="$term->id">{{ $term->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button wire:click="copy" wire:confirm="{{ __('Copy every lesson of that term into this one?') }}">{{ __('Copy the whole school') }}</flux:button>
            </div>
        @endif

        <div class="grid gap-5 lg:grid-cols-[16rem_minmax(0,1fr)]">
            {{-- Subjects, with periods placed against the week's target. --}}
            <aside class="flex flex-col gap-2 lg:sticky lg:top-4 lg:self-start" data-test="palette">
                <flux:text size="sm" class="font-medium">{{ __('Subjects') }}</flux:text>
                <div class="flex flex-wrap gap-1.5 lg:flex-col">
                    @foreach ($week->palette as $item)
                        @php($done = $item['target'] > 0 && $item['placed'] >= $item['target'])
                        <button type="button" wire:click="choose({{ $item['subject']->id }})" wire:key="pick-{{ $item['subject']->id }}"
                            @class([
                                'flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-start text-sm transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent',
                                'border-accent bg-accent/10 ring-1 ring-accent' => $subjectId === $item['subject']->id,
                                'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' => $subjectId !== $item['subject']->id,
                                'opacity-60' => $done && $subjectId !== $item['subject']->id,
                            ])
                            aria-pressed="{{ $subjectId === $item['subject']->id ? 'true' : 'false' }}" data-test="pick-subject">
                            <span class="min-w-0">
                                <span class="block truncate font-medium">{{ $item['subject']->name }}</span>
                                <span @class(['block truncate text-xs', 'text-amber-700 dark:text-amber-400' => ! $item['teacher'], 'text-zinc-500' => $item['teacher']])>
                                    {{ $item['teacher']?->full_name ?? __('No teacher yet') }}
                                </span>
                            </span>
                            <span @class([
                                'shrink-0 rounded-full px-2 py-0.5 text-xs tabular-nums',
                                'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300' => $done,
                                'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300' => $item['placed'] > $item['target'],
                                'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300' => ! $done && $item['placed'] <= $item['target'],
                            ])>{{ $item['placed'] }}/{{ $item['target'] }}</span>
                        </button>
                    @endforeach
                </div>
                @if ($this->currentStream->schoolClass->level === \App\Enums\SchoolLevel::Shs)
                    <flux:checkbox wire:model.live="addToBlock" :label="__('Add electives beside what is there (elective block)')" class="mt-2" data-test="add-to-block" />
                @endif
                <flux:input size="sm" wire:model="venue" :label="__('Venue (optional)')" :placeholder="__('e.g. Science lab')" maxlength="60" />
            </aside>

            {{-- The week: periods down, days across. Scrolls sideways on a phone. --}}
            <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="w-full min-w-[44rem] border-collapse text-sm" data-test="week">
                    <thead>
                        <tr class="bg-zinc-50 dark:bg-zinc-800/60">
                            <th class="w-28 px-3 py-2 text-start font-medium text-zinc-500">{{ __('Time') }}</th>
                            @foreach ($days as $name)
                                <th class="px-2 py-2 text-start font-medium">{{ $name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($week->rows as $row)
                            @if ($row->kind !== \App\Enums\PeriodKind::Lesson)
                                <tr class="bg-zinc-50/70 dark:bg-zinc-800/30" wire:key="row-{{ $row->id }}">
                                    <td class="px-3 py-1 text-xs text-zinc-500 tabular-nums">{{ $row->times() }}</td>
                                    <td colspan="5" class="px-2 py-1 text-center text-xs tracking-wide text-zinc-500">{{ $row->label }}</td>
                                </tr>
                            @else
                                <tr class="border-t border-zinc-100 dark:border-zinc-800" wire:key="row-{{ $row->id }}">
                                    <td class="px-3 py-2 align-top">
                                        <div class="font-medium">{{ $row->label }}</div>
                                        <div class="text-xs text-zinc-500 tabular-nums">{{ $row->times() }}</div>
                                    </td>
                                    @foreach ($days as $day => $name)
                                        @php($lessons = $week->cells[$day][$row->id] ?? [])
                                        @php($busy = $week->busy["{$day}-{$row->id}"] ?? null)
                                        <td class="h-16 p-1 align-top" wire:key="cell-{{ $day }}-{{ $row->id }}">
                                            <div class="flex h-full flex-col gap-1">
                                                @foreach ($lessons as $lesson)
                                                    <div class="group flex items-start justify-between gap-1 rounded-md bg-accent/10 px-2 py-1" data-test="lesson">
                                                        <div class="min-w-0">
                                                            <div class="truncate font-medium">{{ $lesson['subject']->name }}</div>
                                                            <div @class(['truncate text-xs', 'text-amber-700 dark:text-amber-400' => ! $lesson['teacher'], 'text-zinc-500' => $lesson['teacher']])>
                                                                {{ $lesson['teacher']?->full_name ?? __('No teacher') }}@if ($lesson['venue']) · {{ $lesson['venue'] }}@endif
                                                            </div>
                                                        </div>
                                                        <button type="button" class="shrink-0 rounded p-0.5 text-zinc-400 hover:text-red-600 focus-visible:text-red-600" wire:click="remove({{ $lesson['id'] }})" aria-label="{{ __('Remove :subject on :day', ['subject' => $lesson['subject']->name, 'day' => $name]) }}">
                                                            <flux:icon.x-mark variant="micro" />
                                                        </button>
                                                    </div>
                                                @endforeach
                                                @if ($subjectId && $busy)
                                                    <div class="flex-1 rounded-md border border-dashed border-zinc-300 px-2 py-1 text-xs text-zinc-400 dark:border-zinc-600" title="{{ __('The teacher is teaching :what then', ['what' => $busy]) }}" data-test="busy">
                                                        {{ __('Teacher busy') }}
                                                    </div>
                                                @elseif ($subjectId && ($lessons === [] || $addToBlock))
                                                    <button type="button" wire:click="place({{ $day }}, {{ $row->id }})"
                                                        class="flex-1 rounded-md border border-dashed border-zinc-300 text-xs text-zinc-500 transition hover:border-accent hover:bg-accent/5 hover:text-accent focus-visible:border-accent dark:border-zinc-600"
                                                        aria-label="{{ __('Put the chosen subject on :day, :period', ['day' => $name, 'period' => $row->label]) }}" data-test="place">
                                                        {{ $lessons === [] ? __('Place') : __('Add') }}
                                                    </button>
                                                @elseif ($subjectId && $lessons !== [])
                                                    <button type="button" wire:click="place({{ $day }}, {{ $row->id }})" class="rounded text-[11px] text-zinc-400 hover:text-accent" aria-label="{{ __('Replace with the chosen subject on :day, :period', ['day' => $name, 'period' => $row->label]) }}">
                                                        {{ __('Replace') }}
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
