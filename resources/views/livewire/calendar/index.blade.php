@php($colors = ['holiday' => 'red', 'closure' => 'amber', 'event' => 'sky'])
<div class="flex max-w-4xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('School calendar') }}</flux:heading>
            <flux:text>{{ __('Term dates, public holidays, closures and school events. Parents see them in the app. No register is taken on a holiday or closure.') }}</flux:text>
        </div>
        @if ($this->year)
            <div class="flex flex-wrap gap-2">
                <flux:button wire:click="addPublicHolidays" icon="flag" data-test="add-holidays">{{ __('Add public holidays') }}</flux:button>
                <flux:button wire:click="startCreate" variant="primary" icon="plus" data-test="add-event">{{ __('Add a date') }}</flux:button>
            </div>
        @endif
    </div>

    @if (! $this->year)
        <flux:callout variant="secondary" icon="calendar-days">
            <flux:callout.text>{{ __('Set up this academic year first. The calendar follows its terms.') }}</flux:callout.text>
        </flux:callout>
    @else
        <div class="grid gap-3 sm:grid-cols-3">
            @foreach ($this->terms as $term)
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="term-{{ $term->id }}">
                    <flux:text size="sm">{{ $term->name }}</flux:text>
                    <div class="font-medium">{{ $term->starts_on->format('j M') }} – {{ $term->ends_on->format('j M Y') }}</div>
                </div>
            @endforeach
        </div>

        @forelse ($this->events->groupBy(fn ($e) => $e->starts_on->format('F Y')) as $month => $events)
            <section class="flex flex-col" wire:key="month-{{ $month }}">
                <flux:heading size="lg" class="mb-1">{{ $month }}</flux:heading>
                @foreach ($events as $event)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 py-2.5 dark:border-zinc-700" wire:key="event-{{ $event->id }}" data-test="calendar-event">
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="w-28 shrink-0 text-sm tabular-nums text-zinc-500">{{ $event->when() }}</div>
                            <div class="min-w-0">
                                <span class="font-medium">{{ $event->title }}</span>
                                <flux:badge size="sm" :color="$colors[$event->kind->value]" class="ms-1">{{ $event->kind->label() }}</flux:badge>
                                @if ($event->note)<flux:text size="sm">{{ $event->note }}</flux:text>@endif
                            </div>
                        </div>
                        <div class="flex gap-1">
                            <flux:button size="sm" variant="ghost" wire:click="startEdit({{ $event->id }})">{{ __('Edit') }}</flux:button>
                            <flux:button size="sm" variant="ghost" wire:click="delete({{ $event->id }})" wire:confirm="{{ __('Remove :title from the calendar?', ['title' => $event->title]) }}">{{ __('Remove') }}</flux:button>
                        </div>
                    </div>
                @endforeach
            </section>
        @empty
            <flux:text>{{ __('Nothing on the calendar yet. Start with the public holidays, then add your mid-term break and school events.') }}</flux:text>
        @endforelse
    @endif

    <flux:modal name="calendar-event" class="md:w-[30rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? __('Change a date') : __('Add a date') }}</flux:heading>
            <flux:radio.group wire:model.live="form.kind" :label="__('What is it?')" variant="segmented">
                @foreach ($this->kinds() as $kind)
                    <flux:radio :value="$kind->value" :label="$kind->label()" />
                @endforeach
            </flux:radio.group>
            <flux:error name="kind" />
            <flux:input wire:model="form.title" :label="__('Name')" maxlength="100" :placeholder="__('e.g. Sports day, Mid-term break, Eid al-Fitr')" />
            <flux:error name="title" />
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:input type="date" wire:model="form.starts_on" :label="__('First day')" />
                    <flux:error name="starts_on" />
                </div>
                <div>
                    <flux:input type="date" wire:model="form.ends_on" :label="__('Last day (if longer)')" />
                    <flux:error name="ends_on" />
                </div>
            </div>
            @if ($form['kind'] === 'event')
                <div>
                    <flux:input type="time" wire:model="form.starts_at" :label="__('Starts at (optional)')" />
                    <flux:error name="starts_at" />
                </div>
            @endif
            <flux:input wire:model="form.note" :label="__('Note for parents (optional)')" maxlength="255" :placeholder="__('e.g. Children wear house colours')" />
            <flux:error name="note" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
