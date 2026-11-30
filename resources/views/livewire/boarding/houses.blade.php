<div class="flex max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Boarding houses') }}</flux:heading>
            <flux:text>{{ __('Houses, dormitories and beds, and who sleeps where. House masters approve exeats for the boarders in their house.') }}</flux:text>
        </div>
        <flux:button wire:click="startHouse" variant="primary" icon="plus" data-test="add-house">{{ __('Add a house') }}</flux:button>
    </div>

    @unless ($this->offersBoarding)
        <flux:callout icon="information-circle">
            <flux:callout.text>{{ __('Your school does not take boarders yet. Turn boarding on in Fees → Fee structures, then mark students as boarders.') }}</flux:callout.text>
        </flux:callout>
    @endunless

    @if ($this->unallocated > 0)
        <flux:callout icon="exclamation-triangle" color="amber">
            <flux:callout.text>{{ trans_choice(':count boarder has no bed yet. Click a free bed to give them one.|:count boarders have no bed yet. Click a free bed to give them one.', $this->unallocated) }}</flux:callout.text>
        </flux:callout>
    @endif

    @if ($this->houses->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
            <flux:text>{{ __('No houses yet. Add your first boarding house, then its dormitories and beds.') }}</flux:text>
        </div>
    @else
        <div class="flex flex-wrap gap-2" role="tablist">
            @foreach ($this->houses as $item)
                <button type="button" wire:key="house-tab-{{ $item->id }}" wire:click="selectHouse({{ $item->id }})" role="tab" aria-selected="{{ $houseId === $item->id ? 'true' : 'false' }}"
                        @class(['rounded-lg px-3 py-1.5 text-sm font-medium ring-1', 'bg-zinc-900 text-white ring-zinc-900 dark:bg-white dark:text-zinc-900' => $houseId === $item->id, 'ring-zinc-200 hover:bg-zinc-50 dark:ring-zinc-700 dark:hover:bg-zinc-800' => $houseId !== $item->id])>
                    {{ $item->name }}
                </button>
            @endforeach
        </div>

        @if ($this->house)
            @php($house = $this->house)
            <section class="flex flex-col gap-4" data-test="house">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <flux:heading size="lg">{{ $house->name }} <span class="text-sm font-normal text-zinc-500">{{ $house->gender === 'boys' ? __('Boys') : ($house->gender === 'girls' ? __('Girls') : __('Mixed')) }}</span></flux:heading>
                        <flux:text size="sm">{{ $house->masters->isEmpty() ? __('No house master yet') : __('House masters: :names', ['names' => $house->masters->map(fn ($s) => $s->full_name)->join(', ')]) }}</flux:text>
                    </div>
                    <flux:button size="sm" icon="pencil-square" wire:click="startHouse({{ $house->id }})">{{ __('Edit house') }}</flux:button>
                </div>

                @foreach ($house->dormitories as $dormitory)
                    <div wire:key="dorm-{{ $dormitory->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="dormitory">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <flux:heading>{{ $dormitory->name }}
                                <span class="text-sm font-normal text-zinc-500">{{ __(':used of :total beds used', ['used' => $dormitory->beds->filter(fn ($b) => $b->currentAllocation)->count(), 'total' => $dormitory->beds->count()]) }}</span>
                            </flux:heading>
                            <form wire:submit="addBeds({{ $dormitory->id }})" class="flex items-end gap-2">
                                <div class="w-20"><flux:input size="sm" type="number" min="1" wire:model="beds.{{ $dormitory->id }}.from" :placeholder="__('From')" :aria-label="__('First bed number')" /></div>
                                <div class="w-20"><flux:input size="sm" type="number" min="1" wire:model="beds.{{ $dormitory->id }}.to" :placeholder="__('To')" :aria-label="__('Last bed number')" /></div>
                                <flux:button size="sm" type="submit">{{ __('Add beds') }}</flux:button>
                            </form>
                        </div>
                        <flux:error name="beds.{{ $dormitory->id }}" />
                        @if ($dormitory->beds->isEmpty())
                            <flux:text size="sm" class="mt-3">{{ __('No beds yet. Add them by number, e.g. 1 to 24.') }}</flux:text>
                        @else
                            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                                @foreach ($dormitory->beds as $bed)
                                    @php($occupant = $bed->currentAllocation?->student)
                                    <button type="button" wire:key="bed-{{ $bed->id }}" wire:click="openBed({{ $bed->id }})" data-test="bed"
                                            @class(['rounded-lg px-2.5 py-2 text-start text-sm ring-1 transition', 'bg-green-50 ring-green-200 hover:bg-green-100 dark:bg-green-950/30 dark:ring-green-900' => $occupant, 'ring-zinc-200 hover:bg-zinc-50 dark:ring-zinc-700 dark:hover:bg-zinc-800' => ! $occupant])>
                                        <span class="block text-xs text-zinc-500">{{ __('Bed :label', ['label' => $bed->label]) }}</span>
                                        <span class="block truncate font-medium">{{ $occupant?->full_name ?? __('Free') }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                <form wire:submit="addDormitory" class="flex flex-wrap items-end gap-2">
                    <div class="w-64"><flux:input wire:model="dormitoryName" :label="__('Add a dormitory')" :placeholder="__('e.g. Dorm A')" /></div>
                    <flux:button type="submit">{{ __('Add') }}</flux:button>
                    <div class="basis-full"><flux:error name="dormitory" /></div>
                </form>
            </section>
        @endif
    @endif

    <flux:modal name="house" class="md:w-[30rem]">
        <form wire:submit="saveHouse" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $editingHouseId ? __('Edit house') : __('Add a house') }}</flux:heading>
            <flux:input wire:model="houseForm.name" :label="__('Name')" :placeholder="__('e.g. Aggrey House')" />
            <flux:error name="name" />
            <flux:select wire:model="houseForm.gender" :label="__('For')">
                <flux:select.option value="">{{ __('Boys and girls') }}</flux:select.option>
                <flux:select.option value="boys">{{ __('Boys') }}</flux:select.option>
                <flux:select.option value="girls">{{ __('Girls') }}</flux:select.option>
            </flux:select>
            <flux:checkbox.group wire:model="masterIds" :label="__('House masters or mistresses')" class="max-h-56 overflow-y-auto">
                @foreach ($this->staff as $member)
                    <flux:checkbox :value="(string) $member->id" :label="$member->full_name" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="masters" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="bed" class="md:w-[30rem]">
        @if ($this->bed)
            @php($bed = $this->bed)
            <div class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __(':dorm, bed :label', ['dorm' => $bed->dormitory->name, 'label' => $bed->label]) }}</flux:heading>
                @if ($bed->currentAllocation)
                    <flux:text>{{ __(':name has slept here since :date.', ['name' => $bed->currentAllocation->student->full_name, 'date' => $bed->currentAllocation->starts_on->format('j M Y')]) }}</flux:text>
                    <div class="flex justify-end">
                        <flux:button variant="danger" wire:click="releaseBed" wire:confirm="{{ __('Take :name out of this bed?', ['name' => $bed->currentAllocation->student->first_name]) }}">{{ __('Take out of bed') }}</flux:button>
                    </div>
                @else
                    <flux:input wire:model.live.debounce.300ms="boarderSearch" icon="magnifying-glass" :placeholder="__('Search boarders without a bed')" />
                    <div class="flex max-h-72 flex-col overflow-y-auto">
                        @forelse ($this->boarders as $boarder)
                            <button type="button" wire:key="boarder-{{ $boarder->id }}" wire:click="allocate({{ $boarder->id }})" class="rounded-md px-3 py-2 text-start text-sm hover:bg-zinc-100 dark:hover:bg-zinc-800" data-test="boarder">
                                {{ $boarder->full_name }} <span class="text-zinc-500">{{ $boarder->currentEnrolment?->stream->full_name }}</span>
                            </button>
                        @empty
                            <flux:text size="sm">{{ __('No boarders without a bed match.') }}</flux:text>
                        @endforelse
                    </div>
                    <flux:error name="student" />
                    <flux:error name="bed" />
                    <div class="flex justify-end">
                        <flux:button size="sm" variant="ghost" wire:click="removeBed">{{ __('Remove this bed') }}</flux:button>
                    </div>
                    <flux:error name="beds" />
                @endif
            </div>
        @endif
    </flux:modal>
</div>
