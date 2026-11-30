<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Pickup restrictions') }}</flux:heading>
            <flux:text>{{ __('People who must not collect a child, for example under a court order. They show in red at handover. Parents cannot see or change them.') }}</flux:text>
        </div>
        <flux:button wire:click="startAdd" variant="primary" icon="no-symbol" data-test="add-restriction">{{ __('Add a restriction') }}</flux:button>
    </div>

    <div class="flex justify-end">
        <flux:switch wire:model.live="showLifted" :label="__('Show lifted')" align="left" />
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Child') }}</flux:table.column>
            <flux:table.column>{{ __('Must not collect') }}</flux:table.column>
            <flux:table.column>{{ __('Reason') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->restrictions as $restriction)
                <flux:table.row :key="'restriction-'.$restriction->id" data-test="restriction">
                    <flux:table.cell class="align-top">
                        <div class="font-medium">{{ $restriction->student->full_name }}</div>
                        <flux:text size="sm">{{ $restriction->student->currentEnrolment?->stream->full_name }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal align-top">
                        <div class="font-medium text-red-700 dark:text-red-400">{{ $restriction->name }}</div>
                        <flux:text size="sm">{{ collect([$restriction->description, $restriction->phone])->filter()->join(', ') }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal align-top">
                        <div class="text-sm">{{ $restriction->reason }}</div>
                        <flux:text size="sm">{{ __('Set by :name, :date', ['name' => $restriction->setter->name, 'date' => $restriction->created_at->format('j M Y')]) }}</flux:text>
                        @if ($restriction->lifted_at)
                            <flux:badge size="sm" color="zinc" class="mt-1">{{ __('Lifted :date', ['date' => $restriction->lifted_at->format('j M Y')]) }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="text-end align-top">
                        @unless ($restriction->lifted_at)
                            <flux:button size="sm" variant="ghost" wire:click="lift({{ $restriction->id }})"
                                         wire:confirm="{{ __('Lift this restriction? :name will be able to collect if a parent authorises them.', ['name' => $restriction->name]) }}">{{ __('Lift') }}</flux:button>
                        @endunless
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4">{{ __('No restrictions. Add one when the school receives a court order or a written instruction.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @if ($this->canChangeSettings())
        <form wire:submit="saveCutoff" class="flex flex-wrap items-end gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="pickup-settings">
            <div>
                <flux:heading>{{ __('Pickup settings') }}</flux:heading>
                <flux:text size="sm">{{ __('Parents must name a substitute for today before this time. After it, they call the office.') }}</flux:text>
            </div>
            <div class="w-36"><flux:input type="time" wire:model="cutoff" :label="__('Cut-off')" /></div>
            <flux:button type="submit">{{ __('Save') }}</flux:button>
            <div class="basis-full"><flux:error name="cutoff" /></div>
        </form>
    @endif

    <flux:modal name="restriction" class="md:w-[34rem]">
        <form wire:submit="save" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Add a restriction') }}</flux:heading>

            @if ($this->student)
                <div class="flex items-center justify-between rounded-lg bg-zinc-100 px-3 py-2 dark:bg-zinc-800">
                    <span>{{ $this->student->full_name }} <span class="text-zinc-500">{{ $this->student->currentEnrolment?->stream->full_name }}</span></span>
                    <flux:button size="xs" variant="ghost" wire:click="$set('studentId', null)">{{ __('Change') }}</flux:button>
                </div>
            @else
                <flux:input wire:model.live.debounce.300ms="studentSearch" icon="magnifying-glass" :label="__('Child')" :placeholder="__('Name or admission number')" data-test="student-search" />
                <div class="flex flex-col">
                    @foreach ($this->matches as $match)
                        <button type="button" wire:key="match-{{ $match->id }}" wire:click="choose({{ $match->id }})" class="rounded-md px-3 py-2 text-start text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800">
                            {{ $match->full_name }} <span class="text-zinc-500">{{ $match->admission_number }}, {{ $match->currentEnrolment?->stream->full_name }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
            <flux:error name="student" />

            <flux:input wire:model="form.name" :label="__('Name of the person')" maxlength="120" />
            <flux:error name="name" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.phone" type="tel" :label="__('Phone (optional)')" :description="__('Parents then cannot authorise this number.')" />
                <flux:input wire:model="form.description" :label="__('Description (optional)')" :placeholder="__('e.g. Father, tall, beard')" maxlength="200" />
            </div>
            <flux:error name="phone" />
            <flux:textarea wire:model="form.reason" rows="2" :label="__('Reason')" :placeholder="__('e.g. Court order of 12 Oct 2026, copy in the file')" />
            <flux:error name="reason" />
            <div>
                <flux:label>{{ __('Photo (optional)') }}</flux:label>
                <input type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="mt-2 block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 dark:file:bg-zinc-800">
                <flux:error name="photo" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Save restriction') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
