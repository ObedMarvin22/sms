@php($meeting = $this->meeting())
<div class="flex max-w-4xl flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ $meeting->title }}</flux:heading>
            <flux:text>{{ $meeting->when() }}@if ($this->isToday()) · <span class="font-medium text-green-700 dark:text-green-400">{{ __('today') }}</span>@endif</flux:text>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            @if ($this->canManage())
                <flux:select wire:model.live="teacherId" :label="__('Show')" class="w-64">
                    <flux:select.option value="">{{ __('Every teacher') }}</flux:select.option>
                    @foreach ($this->summary() as $t)
                        <flux:select.option :value="$t['staff']->id">{{ $t['staff']->full_name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:button icon="printer" :href="route('meetings.day.pdf', ['meeting' => $meeting->id, 'teacher' => $teacherId ?: null])" target="_blank">
                {{ $this->teacher ? __('Print my list') : __('Print every list') }}
            </flux:button>
        </div>
    </div>

    <flux:error name="attended" />
    <flux:error name="cancel" />

    @if ($this->teacher === null)
        {{-- The head's view: every teacher at a glance. --}}
        @php($summary = $this->summary())
        <div class="grid gap-3 sm:grid-cols-3" data-test="totals">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text size="sm">{{ __('Booked in the app') }}</flux:text>
                <p class="text-2xl font-semibold tabular-nums">{{ collect($summary)->sum('booked') }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text size="sm">{{ __('Walk-ins') }}</flux:text>
                <p class="text-2xl font-semibold tabular-nums">{{ collect($summary)->sum('walk_ins') }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text size="sm">{{ __('Families seen') }}</flux:text>
                <p class="text-2xl font-semibold tabular-nums">{{ collect($summary)->sum('came') }}</p>
            </div>
        </div>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Teacher') }}</flux:table.column>
                <flux:table.column>{{ __('Where') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Booked') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Walk-ins') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Seen') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($summary as $t)
                    <flux:table.row :key="'t'.$t['staff']->id" data-test="teacher-summary">
                        <flux:table.cell>
                            <button type="button" wire:click="show({{ $t['staff']->id }})" class="text-left font-medium hover:underline">{{ $t['staff']->full_name }}</button>
                            <div class="text-xs text-zinc-500">{{ implode('; ', $t['roles']) }}</div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $t['location'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $t['booked'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $t['walk_ins'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $t['came'] }}</flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5">{{ __('No teachers meet parents at this meeting yet. Check the class teachers for this year.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @else
        @php($setting = \App\Support\Meetings\MeetingDay::setting($meeting, $this->teacher))
        <flux:text>
            {{ $this->teacher->full_name }}@if ($setting?->location) · {{ $setting->location }}@endif
        </flux:text>
        <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="day-list">
            @foreach ($this->rows() as $row)
                @php($b = $row['booking'])
                <li wire:key="row-{{ $row['start'] }}" @class(['flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3', 'bg-zinc-50 dark:bg-zinc-800/40' => $row['state'] === 'blocked'])>
                    <span class="w-24 shrink-0 text-sm tabular-nums text-zinc-500">{{ $row['start'] }}–{{ $row['end'] }}</span>
                    @if ($row['state'] === 'booked')
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ $b->student->full_name }}
                                <span class="font-normal text-zinc-500">· {{ $b->student->currentEnrolment?->stream?->full_name }}</span>
                            </p>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                {{ $b->familyName() }}@if ($b->guardian_id === null) <flux:badge size="sm" color="amber" class="ml-1">{{ __('walk-in') }}</flux:badge>@endif
                                @if ($b->topic)<span class="block">{{ __('About: :topic', ['topic' => $b->topic]) }}</span>@endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($b->attended_at === null)
                                <flux:button size="sm" variant="ghost" wire:click="cancelBooking({{ $b->id }})" wire:confirm="{{ __('Take :name off the list? The time becomes free.', ['name' => $b->familyName()]) }}">{{ __('Cancel') }}</flux:button>
                            @endif
                            <flux:button size="sm" :variant="$b->attended_at ? 'primary' : 'outline'" :icon="$b->attended_at ? 'check' : null"
                                wire:click="toggleCame({{ $b->id }})" aria-pressed="{{ $b->attended_at ? 'true' : 'false' }}" data-test="came">
                                {{ $b->attended_at ? __('Came') : __('Mark as came') }}
                            </flux:button>
                        </div>
                    @elseif ($row['state'] === 'blocked')
                        <span class="flex-1 text-sm text-zinc-500">{{ __('Not available') }}</span>
                    @elseif ($walkInAt === $row['start'])
                        <form wire:submit="addWalkIn" class="grid flex-1 gap-3 sm:grid-cols-2" data-test="walk-in-form">
                            <div class="sm:col-span-2">
                                <flux:select wire:model="walkInStudent" :label="__('Pupil')" :placeholder="__('Choose a pupil')">
                                    @foreach ($this->pupils()->groupBy(fn ($s) => $s->currentEnrolment->stream->full_name ?? '') as $stream => $pupils)
                                        <optgroup label="{{ $stream }}">
                                            @foreach ($pupils as $p)
                                                <flux:select.option :value="$p->id">{{ $p->full_name }}</flux:select.option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                </flux:select>
                                <flux:error name="walk_in_student" />
                            </div>
                            <div><flux:input wire:model="walkInName" :label="__('Who came')" maxlength="100" :placeholder="__('e.g. Mr Mensah (father)')" /><flux:error name="walk_in_name" /></div>
                            <div><flux:input wire:model="walkInTopic" :label="__('About (optional)')" maxlength="200" /><flux:error name="walk_in_topic" /></div>
                            <flux:error name="walk_in" class="sm:col-span-2" />
                            <div class="flex gap-2 sm:col-span-2">
                                <flux:button type="submit" variant="primary" size="sm">{{ __('Add at :at', ['at' => $row['start']]) }}</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="$set('walkInAt', null)">{{ __('Close') }}</flux:button>
                            </div>
                        </form>
                    @else
                        <span class="flex-1 text-sm text-zinc-400">{{ __('Free') }}</span>
                        @if (! $meeting->meets_on->isPast() || $this->isToday())
                            <flux:button size="sm" variant="ghost" icon="plus" wire:click="startWalkIn('{{ $row['start'] }}')">{{ __('Walk-in') }}</flux:button>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
        <flux:text size="sm">{{ __('Add anyone who walks in to a free time, and tick each family as you see them.') }}</flux:text>
    @endif
</div>
