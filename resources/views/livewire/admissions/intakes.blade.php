<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Open admissions') }}</flux:heading>
            <flux:text>{{ __('The classes taking applications. Parents apply on the school\'s Apply page while a class is open.') }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @if (Route::has('admissions.apply'))
                <flux:button icon="link" :href="route('admissions.apply')" target="_blank">{{ __('See the Apply page') }}</flux:button>
            @endif
            <flux:button variant="primary" icon="plus" wire:click="startCreate" data-test="add-intake">{{ __('Open a class') }}</flux:button>
        </div>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Class') }}</flux:table.column>
            <flux:table.column>{{ __('Entry') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Places') }}</flux:table.column>
            <flux:table.column>{{ __('Fee') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->intakes as $intake)
                <flux:table.row :key="'intake-'.$intake->id" data-test="intake">
                    <flux:table.cell class="font-medium">{{ $intake->schoolClass->name }}</flux:table.cell>
                    <flux:table.cell>{{ $intake->entry_year }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$intake->isOpen() ? 'green' : 'zinc'">{{ $intake->state() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>{{ $intake->places ?? __('No limit') }}</flux:table.cell>
                    <flux:table.cell class="tabular-nums">{{ $intake->fee->isZero() ? __('Free') : $intake->fee->format() }}</flux:table.cell>
                    <flux:table.cell class="text-end whitespace-nowrap">
                        <flux:button size="sm" variant="ghost" wire:click="startEdit({{ $intake->id }})">{{ __('Edit') }}</flux:button>
                        @if ($intake->closed_at === null && $intake->closes_on->gte(today()))
                            <flux:button size="sm" variant="ghost" wire:click="toggle({{ $intake->id }})" wire:confirm="{{ __('Stop taking applications for :class now?', ['class' => $intake->schoolClass->name]) }}">{{ __('Close now') }}</flux:button>
                        @elseif ($intake->closed_at !== null)
                            <flux:button size="sm" variant="ghost" wire:click="toggle({{ $intake->id }})">{{ __('Open again') }}</flux:button>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ __('No class is taking applications yet. Open one to start online admissions.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="intake" class="md:w-[36rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingId ? __('Change admissions for a class') : __('Open a class for applications') }}</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:select wire:model="form.school_class_id" :label="__('Class')">
                        @foreach ($this->classes as $class)
                            <flux:select.option :value="$class->id">{{ $class->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="school_class_id" />
                </div>
                <div>
                    <flux:input wire:model="form.entry_year" :label="__('Entry year')" placeholder="2027/2028" />
                    <flux:error name="entry_year" />
                </div>
                <div>
                    <flux:input type="date" wire:model="form.opens_on" :label="__('Opens')" />
                    <flux:error name="opens_on" />
                </div>
                <div>
                    <flux:input type="date" wire:model="form.closes_on" :label="__('Closes')" />
                    <flux:error name="closes_on" />
                </div>
                <div>
                    <flux:input type="number" min="1" wire:model="form.places" :label="__('Places (optional)')" :placeholder="__('No limit')" />
                    <flux:error name="places" />
                </div>
                <div>
                    <flux:input wire:model="form.fee" :label="__('Application fee in GH₵ (optional)')" :placeholder="__('Free')" inputmode="decimal" />
                    <flux:error name="fee" />
                </div>
            </div>
            <div>
                <flux:textarea wire:model="form.documents" rows="3" :label="__('Documents parents upload, one per line')" />
                <flux:error name="documents" />
            </div>
            <div>
                <flux:textarea wire:model="form.note" rows="3" :label="__('Note for parents (optional)')" :placeholder="__('e.g. Shortlisted children sit a short entrance test on a Saturday morning.')" />
                <flux:error name="note" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
