<div class="flex max-w-4xl flex-col gap-6" data-test="leave-types">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Leave types') }}</flux:heading>
            <flux:text>{{ __('The leave your staff can take, and how many days a year. The leave year is the academic year.') }}</flux:text>
        </div>
        @if ($this->types()->isNotEmpty())
            <flux:button variant="primary" icon="plus" wire:click="startCreate">{{ __('Add leave type') }}</flux:button>
        @endif
    </div>

    @if ($this->types()->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.calendar-days class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No leave types yet') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('Start from the usual ones under the Labour Act (annual leave of 15 working days, sick, maternity of 12 weeks, paternity, compassionate and study leave), then change any to suit your school.') }}</flux:text>
            <div class="flex gap-2">
                <flux:button variant="primary" wire:click="setUpDefaults">{{ __('Add the usual leave types') }}</flux:button>
                <flux:button variant="ghost" wire:click="startCreate">{{ __('Add one myself') }}</flux:button>
            </div>
        </div>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Leave') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Days a year') }}</flux:table.column>
                <flux:table.column>{{ __('Counted in') }}</flux:table.column>
                <flux:table.column>{{ __('Who can take it') }}</flux:table.column>
                <flux:table.column>{{ __('Pay') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->types() as $t)
                    <flux:table.row :key="'lt'.$t->id">
                        <flux:table.cell>
                            <span @class(['font-medium', 'text-zinc-400 line-through' => ! $t->active])>{{ $t->name }}</span>
                            @unless ($t->active)<flux:badge size="sm" class="ms-2">{{ __('Switched off') }}</flux:badge>@endunless
                            @if ($t->carry_over_max)<div class="text-xs text-zinc-500">{{ __('Up to :n days carry over', ['n' => $t->carry_over_max]) }}</div>@endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $t->days_per_year ?? __('No limit') }}</flux:table.cell>
                        <flux:table.cell>{{ $t->counts === 'calendar' ? __('Calendar days') : __('Working days') }}</flux:table.cell>
                        <flux:table.cell>{{ ['all' => __('Everyone'), 'female' => __('Women'), 'male' => __('Men')][$t->for] }}</flux:table.cell>
                        <flux:table.cell>{{ $t->paid ? __('Paid') : __('Unpaid') }}</flux:table.cell>
                        <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="startEdit({{ $t->id }})">{{ __('Edit') }}</flux:button></flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
        <flux:text size="sm">{{ __('Working days skip weekends, public holidays and school closures on the school calendar.') }}</flux:text>
    @endif

    <flux:modal name="leave-type" class="md:w-[30rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? __('Change leave type') : __('Add leave type') }}</flux:heading>
            <div><flux:input wire:model="form.name" :label="__('Name')" maxlength="60" /><flux:error name="name" /></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><flux:input wire:model="form.days_per_year" :label="__('Days a year')" inputmode="numeric" :placeholder="__('No limit')" /><flux:error name="days_per_year" /></div>
                <div>
                    <flux:select wire:model="form.counts" :label="__('Counted in')">
                        <flux:select.option value="working">{{ __('Working days') }}</flux:select.option>
                        <flux:select.option value="calendar">{{ __('Calendar days') }}</flux:select.option>
                    </flux:select>
                </div>
                <div>
                    <flux:select wire:model="form.for" :label="__('Who can take it')">
                        <flux:select.option value="all">{{ __('Everyone') }}</flux:select.option>
                        <flux:select.option value="female">{{ __('Women') }}</flux:select.option>
                        <flux:select.option value="male">{{ __('Men') }}</flux:select.option>
                    </flux:select>
                </div>
                <div><flux:input type="number" min="0" max="30" wire:model="form.carry_over_max" :label="__('Days that can carry over')" /><flux:error name="carry_over_max" /></div>
            </div>
            <flux:checkbox wire:model="form.paid" :label="__('Paid leave')" />
            @if ($editingId)<flux:checkbox wire:model="form.active" :label="__('Staff can take this leave')" />@endif
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
