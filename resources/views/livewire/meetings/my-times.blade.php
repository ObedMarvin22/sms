<div class="flex max-w-3xl flex-col gap-5">
    <div>
        <flux:heading size="xl">{{ __('My PTA meetings') }}</flux:heading>
        <flux:text>{{ __('Tell parents where to find you, and untick any time you are not available. Parents book the times left free.') }}</flux:text>
    </div>

    @if ($this->meetings->isEmpty())
        <flux:text data-test="no-meetings">{{ __('You have no PTA meeting coming up.') }}</flux:text>
    @else
        <div class="flex flex-wrap items-end gap-3">
            <flux:select wire:model.live="meetingId" :label="__('Meeting')" class="w-72">
                @foreach ($this->meetings as $m)
                    <flux:select.option :value="$m->id">{{ $m->title }}, {{ $m->meets_on->format('j M') }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($this->canManage())
                <flux:select wire:model.live="teacherId" :label="__('Teacher')" class="w-60">
                    @foreach ($this->teachers() as $id => $t)
                        <flux:select.option :value="$id">{{ $t['staff']->full_name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>

        @if ($this->meeting && $this->teacher)
            <form wire:submit="save" class="flex flex-col gap-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:text>{{ $this->meeting->when() }} · {{ $this->teacher->full_name }}</flux:text>
                    <flux:button size="sm" variant="ghost" icon="clipboard-document-list" :href="route('meetings.day', ['meeting' => $this->meeting->id, 'teacher' => $this->canManage() ? $this->teacher->id : null])" wire:navigate>{{ __('My list for the day') }}</flux:button>
                </div>
                <div>
                    <flux:input wire:model="location" :label="__('Where parents find you')" maxlength="80" :placeholder="__('e.g. Primary 4A classroom')" />
                    <flux:error name="location" />
                </div>
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">{{ __('Times') }}</legend>
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-6" data-test="slots">
                        @foreach ($this->slots() as $slot)
                            @php($free = ! in_array($slot['start'], $blocked, true))
                            <button type="button" wire:click="toggle('{{ $slot['start'] }}')" wire:key="slot-{{ $slot['start'] }}"
                                @disabled($slot['booked'])
                                aria-pressed="{{ $free ? 'true' : 'false' }}"
                                title="{{ $slot['booked'] ? __('A parent has booked this time') : '' }}"
                                @class([
                                    'rounded-lg border px-2 py-2 text-sm tabular-nums transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent',
                                    'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-700 dark:bg-sky-950/40 dark:text-sky-300' => $slot['booked'],
                                    'border-accent bg-accent/10 font-medium' => $free && ! $slot['booked'],
                                    'border-zinc-200 text-zinc-400 line-through dark:border-zinc-700' => ! $free,
                                ])>
                                {{ $slot['start'] }}@if ($slot['booked'])<span class="block text-[11px]">{{ __('booked') }}</span>@endif
                            </button>
                        @endforeach
                    </div>
                    <flux:text size="sm" class="mt-2">{{ __('Tap a time to make it unavailable (crossed out), and again to free it.') }}</flux:text>
                    <flux:error name="blocked" />
                </fieldset>
                <div><flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button></div>
            </form>
        @endif
    @endif
</div>
