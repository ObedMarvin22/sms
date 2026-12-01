<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Bell schedules') }}</flux:heading>
            <flux:text>{{ __('The school day: lesson periods, breaks and assembly, the same Monday to Friday. Each class follows one day.') }}</flux:text>
        </div>
        @if ($this->schedules->isNotEmpty())
            <flux:button wire:click="startCreate" variant="primary" icon="plus" data-test="add-schedule">{{ __('Add a school day') }}</flux:button>
        @endif
    </div>

    @if ($this->schedules->isEmpty())
        <flux:callout icon="clock" data-test="no-schedules">
            <flux:callout.heading>{{ __('No school day set up yet') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Start with the usual two: a Primary day of 35-minute periods and a Secondary day of 40-minute periods for JHS and SHS. You can change every time.') }}</flux:callout.text>
            <x-slot name="actions"><flux:button variant="primary" wire:click="setUpDefaults" data-test="set-up-defaults">{{ __('Set up the usual school days') }}</flux:button></x-slot>
        </flux:callout>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($this->schedules as $schedule)
                <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" wire:key="schedule-{{ $schedule->id }}" data-test="schedule">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <flux:heading size="lg">{{ $schedule->name }}</flux:heading>
                            @if ($schedule->is_default)<flux:badge size="sm" color="green">{{ __('Default') }}</flux:badge>@endif
                        </div>
                        <div class="flex gap-1">
                            <flux:button size="sm" variant="ghost" wire:click="startEdit({{ $schedule->id }})">{{ __('Edit') }}</flux:button>
                            @unless ($schedule->is_default)
                                <flux:button size="sm" variant="ghost" wire:click="makeDefault({{ $schedule->id }})">{{ __('Make default') }}</flux:button>
                                <flux:button size="sm" variant="ghost" wire:click="delete({{ $schedule->id }})" wire:confirm="{{ __('Remove :name? Its classes will follow the default.', ['name' => $schedule->name]) }}">{{ __('Remove') }}</flux:button>
                            @endunless
                        </div>
                    </div>
                    <div class="flex flex-col">
                        @foreach ($schedule->periods as $period)
                            <div @class([
                                'flex items-center justify-between gap-3 border-b border-zinc-100 py-1.5 text-sm last:border-0 dark:border-zinc-800',
                                'text-zinc-500' => $period->kind !== \App\Enums\PeriodKind::Lesson,
                            ]) wire:key="period-{{ $period->id }}">
                                <span @class(['font-medium' => $period->kind === \App\Enums\PeriodKind::Lesson])>{{ $period->label }}</span>
                                <span class="tabular-nums">{{ $period->times() }}</span>
                            </div>
                        @endforeach
                    </div>
                    <flux:text size="sm" class="mt-2">
                        {{ trans_choice(':count lesson a day|:count lessons a day', $schedule->periods->where('kind', \App\Enums\PeriodKind::Lesson)->count()) }} ·
                        {{ trans_choice(':count class|:count classes', $schedule->classes_count) }}
                    </flux:text>
                </section>
            @endforeach
        </div>

        <section class="flex flex-col gap-2">
            <flux:heading size="lg">{{ __('Which day each class follows') }}</flux:heading>
            <div class="grid gap-x-6 sm:grid-cols-2">
                @foreach ($this->classes as $class)
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-100 py-2 dark:border-zinc-800" wire:key="class-{{ $class->id }}" data-test="class-schedule">
                        <span>{{ $class->name }}</span>
                        <flux:select size="sm" class="max-w-48" wire:change="assign({{ $class->id }}, $event.target.value)" :aria-label="__('School day for :class', ['class' => $class->name])">
                            <flux:select.option value="" :selected="$class->bell_schedule_id === null">{{ __('Default') }}</flux:select.option>
                            @foreach ($this->schedules as $schedule)
                                <flux:select.option :value="$schedule->id" :selected="$class->bell_schedule_id === $schedule->id">{{ $schedule->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <flux:modal name="bell-schedule" class="md:w-[44rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? __('Change the school day') : __('Add a school day') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" maxlength="60" :placeholder="__('e.g. Primary day')" />
            <flux:error name="name" />

            <div class="flex flex-col gap-2">
                <div class="hidden grid-cols-[1fr_8rem_6rem_6rem_2rem] gap-2 text-xs font-medium text-zinc-500 sm:grid">
                    <span>{{ __('Name') }}</span><span>{{ __('Kind') }}</span><span>{{ __('Starts') }}</span><span>{{ __('Ends') }}</span><span></span>
                </div>
                @foreach ($periods as $i => $row)
                    <div class="grid grid-cols-2 gap-2 border-b border-zinc-100 pb-2 sm:grid-cols-[1fr_8rem_6rem_6rem_2rem] sm:border-0 sm:pb-0 dark:border-zinc-800" wire:key="row-{{ $row['id'] ?? 'new-'.$i }}" data-test="period-row">
                        <flux:input size="sm" class="col-span-2 sm:col-span-1" wire:model="periods.{{ $i }}.label" maxlength="40" :aria-label="__('Row name')" />
                        <flux:select size="sm" class="col-span-2 sm:col-span-1" wire:model="periods.{{ $i }}.kind" :aria-label="__('Kind')">
                            @foreach ($this->kinds() as $kind)
                                <flux:select.option :value="$kind->value">{{ $kind->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:input size="sm" type="time" wire:model="periods.{{ $i }}.starts_at" :aria-label="__('Starts')" />
                        <flux:input size="sm" type="time" wire:model="periods.{{ $i }}.ends_at" :aria-label="__('Ends')" />
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeRow({{ $i }})" :aria-label="__('Remove this row')" />
                        @foreach (['label', 'kind', 'starts_at', 'ends_at'] as $field)
                            <flux:error name="periods.{{ $i }}.{{ $field }}" class="col-span-full" />
                        @endforeach
                        <flux:error name="periods.{{ $i }}" class="col-span-full" />
                    </div>
                @endforeach
                <flux:error name="periods" />
                <div><flux:button size="sm" icon="plus" wire:click="addRow" data-test="add-row">{{ __('Add a row') }}</flux:button></div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
