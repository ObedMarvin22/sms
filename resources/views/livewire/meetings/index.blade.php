@php($classNames = $this->classes->pluck('name', 'id'))
<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('PTA meetings') }}</flux:heading>
            <flux:text>{{ __('Days when parents meet their children\'s teachers. Parents book a slot with each teacher in the parent app.') }}</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="startCreate" data-test="add-meeting">{{ __('Set up a meeting') }}</flux:button>
    </div>

    <div class="flex flex-col gap-3">
        @forelse ($this->meetings as $meeting)
            @php($size = $this->sizes($meeting))
            <section class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="meeting-{{ $meeting->id }}" data-test="meeting">
                <div class="min-w-0">
                    <flux:heading size="lg">{{ $meeting->title }}</flux:heading>
                    <flux:text>{{ $meeting->when() }} · {{ __(':min-minute slots', ['min' => $meeting->slot_minutes]) }}@if ($meeting->break_starts_at) · {{ __('break :from–:to', ['from' => substr($meeting->break_starts_at, 0, 5), 'to' => substr($meeting->break_ends_at, 0, 5)]) }}@endif</flux:text>
                    <flux:text size="sm" class="mt-1">
                        {{ $meeting->teachers === \App\Models\PtaMeeting::ALL_TEACHERS ? __('Class and subject teachers') : __('Class teachers only') }} ·
                        {{ $meeting->school_class_ids === null ? __('every class') : collect($meeting->school_class_ids)->map(fn ($id) => $classNames[$id] ?? null)->filter()->join(', ') }} ·
                        {{ trans_choice(':count teacher|:count teachers', $size['teachers']) }}, {{ trans_choice(':count slot each|:count slots each', $size['slots']) }}
                    </flux:text>
                    <flux:text size="sm">
                        @if ($meeting->bookingIsOpen())
                            <span class="font-medium text-green-700 dark:text-green-400">{{ __('Booking open until :at', ['at' => $meeting->booking_closes_at->format('D j M, H:i')]) }}</span>
                        @elseif (now()->lt($meeting->booking_opens_at))
                            {{ __('Booking opens :at', ['at' => $meeting->booking_opens_at->format('D j M, H:i')]) }}
                        @else
                            {{ __('Booking closed') }}
                        @endif
                    </flux:text>
                </div>
                <div class="flex shrink-0 gap-1">
                    <flux:button size="sm" variant="ghost" :href="route('meetings.day', $meeting->id)" wire:navigate>{{ __('On the day') }}</flux:button>
                    <flux:button size="sm" variant="ghost" wire:click="startEdit({{ $meeting->id }})">{{ __('Edit') }}</flux:button>
                </div>
            </section>
        @empty
            <flux:text>{{ __('No meetings yet. Set one up and parents can book their slots in the app.') }}</flux:text>
        @endforelse
    </div>

    <flux:modal name="meeting" class="md:w-[38rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? __('Change the meeting') : __('Set up a meeting') }}</flux:heading>
            <div><flux:input wire:model="form.title" :label="__('Name')" maxlength="100" /><flux:error name="title" /></div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><flux:input type="date" wire:model="form.meets_on" :label="__('Day')" /><flux:error name="meets_on" /></div>
                <div><flux:input type="time" wire:model="form.starts_at" :label="__('From')" /><flux:error name="starts_at" /></div>
                <div><flux:input type="time" wire:model="form.ends_at" :label="__('Until')" /><flux:error name="ends_at" /></div>
                <div>
                    <flux:select wire:model="form.slot_minutes" :label="__('Each slot')">
                        @foreach ([5, 10, 15, 20, 30] as $minutes)
                            <flux:select.option :value="$minutes">{{ __(':n minutes', ['n' => $minutes]) }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="slot_minutes" />
                </div>
                <div><flux:input type="time" wire:model="form.break_starts_at" :label="__('Break from (optional)')" /><flux:error name="break_starts_at" /></div>
                <div><flux:input type="time" wire:model="form.break_ends_at" :label="__('Break until')" /></div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><flux:input type="datetime-local" wire:model="form.booking_opens_at" :label="__('Parents can book from')" /><flux:error name="booking_opens_at" /></div>
                <div><flux:input type="datetime-local" wire:model="form.booking_closes_at" :label="__('Until')" /><flux:error name="booking_closes_at" /></div>
            </div>
            <flux:radio.group wire:model="form.teachers" :label="__('Parents meet')" variant="segmented">
                <flux:radio value="all" :label="__('Class and subject teachers')" />
                <flux:radio value="class" :label="__('Class teachers only')" />
            </flux:radio.group>
            <flux:error name="teachers" />
            <flux:checkbox.group wire:model="form.school_class_ids" :label="__('For which classes? Leave all unticked for every class.')" class="max-h-40 overflow-y-auto">
                @foreach ($this->classes as $class)
                    <flux:checkbox :value="(string) $class->id" :label="$class->name" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="school_class_ids" />
            <div><flux:input wire:model="form.note" :label="__('Note for parents (optional)')" maxlength="255" :placeholder="__('e.g. Report cards will be ready to discuss.')" /><flux:error name="note" /></div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
