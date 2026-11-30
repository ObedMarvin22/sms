@php
    $photo = fn (string $kind, int $id) => route('pickup.photo', ['kind' => $kind, 'id' => $id]);
@endphp

<div class="flex max-w-6xl flex-col gap-6" wire:poll.30s>
    <div>
        <flux:heading size="xl">{{ __('Handover') }}</flux:heading>
        <flux:text>{{ __('Release a child only to someone on their list. Check the face, and the PIN or one-time code. If you cannot verify them, hold the child.') }}</flux:text>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Child\'s name or admission number')" data-test="handover-search" autofocus />

            @if ($this->matches->isNotEmpty())
                <div class="flex flex-col divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                    @foreach ($this->matches as $match)
                        <button type="button" wire:key="match-{{ $match->id }}" wire:click="choose({{ $match->id }})" class="flex items-center justify-between px-4 py-3 text-start hover:bg-zinc-50 dark:hover:bg-zinc-800/60" data-test="match">
                            <span class="font-medium">{{ $match->full_name }}</span>
                            <span class="text-sm text-zinc-500">{{ $match->currentEnrolment?->stream->full_name }}</span>
                        </button>
                    @endforeach
                </div>
            @elseif (mb_strlen(trim($search)) >= 2)
                <flux:text>{{ __('No child matches ":search" in the classes you hand over.', ['search' => $search]) }}</flux:text>
            @endif

            @if ($this->student)
                @php($student = $this->student)
                @php($options = $this->options)
                <section class="rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="child-panel">
                    <header class="flex items-center justify-between gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                        <div>
                            <flux:heading size="lg">{{ $student->full_name }}</flux:heading>
                            <flux:text size="sm">{{ $student->currentEnrolment?->stream->full_name }} · {{ $student->admission_number }}</flux:text>
                        </div>
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('studentId', null)" :aria-label="__('Close')" />
                    </header>

                    {{-- Restrictions first, impossible to miss --}}
                    @foreach ($options['restrictions'] as $restriction)
                        <div wire:key="restriction-{{ $restriction->id }}" class="flex gap-3 border-b-2 border-red-600 bg-red-50 px-4 py-3 dark:bg-red-950/40" role="alert" data-test="restriction">
                            @if ($restriction->photo_path)
                                <img src="{{ $photo('restriction', $restriction->id) }}" alt="" class="size-16 shrink-0 rounded-lg object-cover ring-2 ring-red-600">
                            @else
                                <flux:icon.no-symbol class="size-8 shrink-0 text-red-600" />
                            @endif
                            <div>
                                <div class="font-semibold text-red-800 dark:text-red-200">{{ __('Must NOT collect: :name', ['name' => $restriction->name]) }}</div>
                                <div class="text-sm text-red-800 dark:text-red-200">{{ collect([$restriction->description, $restriction->phone])->filter()->join(', ') }}</div>
                                <div class="text-sm text-red-700 dark:text-red-300">{{ $restriction->reason }}</div>
                            </div>
                        </div>
                    @endforeach

                    @if ($options['boarder'])
                        @if ($options['exeat'])
                            <div class="border-b border-zinc-200 bg-sky-50 px-4 py-3 text-sm dark:border-zinc-700 dark:bg-sky-950/30" data-test="exeat">
                                <span class="font-medium">{{ __('Boarder on an approved exeat') }}</span>:
                                {{ __('leaves with :name, back by :back.', ['name' => $options['exeat']->collector_name, 'back' => $options['exeat']->returns_at->format('D j M H:i')]) }}
                            </div>
                        @else
                            <div class="border-b-2 border-red-600 bg-red-50 px-4 py-3 text-sm font-medium text-red-800 dark:bg-red-950/40 dark:text-red-200" role="alert" data-test="no-exeat">
                                {{ __('Boarder with no approved exeat for now. Do not release; only a head can decide otherwise.') }}
                            </div>
                        @endif
                    @endif
                    <div class="px-4 pt-2"><flux:error name="exeat" /></div>

                    <div class="flex flex-col divide-y divide-zinc-100 dark:divide-zinc-800">
                        {{-- Today's substitutes --}}
                        @foreach ($options['substitutes'] as $sub)
                            @php($key = 'substitute-'.$sub->id)
                            <div wire:key="{{ $key }}" class="bg-amber-50/60 p-4 dark:bg-amber-950/20" data-test="option">
                                <div class="flex gap-3">
                                    @if ($sub->photo_path)<img src="{{ $photo('substitute', $sub->id) }}" alt="" class="size-20 shrink-0 rounded-lg object-cover">@endif
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2"><span class="font-medium">{{ $sub->name }}</span><flux:badge size="sm" color="amber">{{ __('Substitute, today only') }}</flux:badge></div>
                                        <flux:text size="sm">{{ __(':relationship, named by :guardian', ['relationship' => $sub->relationship, 'guardian' => $sub->guardian->name]) }}</flux:text>
                                    </div>
                                </div>
                                @include('livewire.pickup.partials.release-form', ['key' => $key, 'kind' => 'substitute', 'id' => $sub->id, 'codeLabel' => __('One-time code'), 'faceLabel' => $sub->photo_path ? __('Face matches the photo') : __('I have checked who this is')])
                            </div>
                        @endforeach

                        {{-- Authorised pickup persons --}}
                        @foreach ($options['persons'] as $link)
                            @php($person = $link->person)
                            @php($key = 'pickup_person-'.$person->id)
                            <div wire:key="{{ $key }}" class="p-4" data-test="option">
                                <div class="flex gap-3">
                                    @if ($person->photo_path)
                                        <img src="{{ $photo('person', $person->id) }}" alt="" class="size-20 shrink-0 rounded-lg object-cover">
                                    @else
                                        <span class="grid size-20 shrink-0 place-items-center rounded-lg bg-zinc-100 text-xl font-semibold dark:bg-zinc-800">{{ mb_substr($person->name, 0, 1) }}</span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium">{{ $person->name }}</span>
                                            @if ($person->verified_at)
                                                <flux:badge size="sm" color="green">{{ __('Verified') }}</flux:badge>
                                            @else
                                                <flux:badge size="sm" color="amber">{{ __('First pickup: compare the face carefully') }}</flux:badge>
                                            @endif
                                        </div>
                                        <flux:text size="sm">{{ $person->relationship }}@if ($person->vehicle_plate) · {{ $person->vehicle_type }} {{ $person->vehicle_plate }}@endif</flux:text>
                                        @unless ($link->isPermanent())
                                            <flux:text size="sm">{{ __('Allowed :from to :until', ['from' => $link->valid_from?->format('j M') ?? '…', 'until' => $link->valid_until?->format('j M')]) }}</flux:text>
                                        @endunless
                                    </div>
                                </div>
                                @include('livewire.pickup.partials.release-form', ['key' => $key, 'kind' => 'pickup_person', 'id' => $person->id, 'codeLabel' => __('Their PIN'), 'faceLabel' => __('Face matches the photo')])
                            </div>
                        @endforeach

                        {{-- Guardians allowed to collect --}}
                        @foreach ($options['guardians'] as $link)
                            @php($key = 'guardian-'.$link->guardian_id)
                            <div wire:key="{{ $key }}" class="p-4" data-test="option">
                                <div class="font-medium">{{ $link->guardian->name }}</div>
                                <flux:text size="sm">{{ $link->relationship->label() }}</flux:text>
                                @include('livewire.pickup.partials.release-form', ['key' => $key, 'kind' => 'guardian', 'id' => $link->guardian_id, 'codeLabel' => null, 'faceLabel' => __('I know this parent, or have checked their ID')])
                            </div>
                        @endforeach

                        @if ($options['substitutes']->isEmpty() && $options['persons']->isEmpty() && $options['guardians']->isEmpty())
                            <div class="p-4"><flux:text>{{ __('Nobody is on this child\'s pickup list today. Do not release; contact a head.') }}</flux:text></div>
                        @endif
                    </div>

                    <footer class="flex flex-col gap-3 border-t border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:checkbox wire:model="again" :label="__('Record another handover today (e.g. the child came back)')" />
                        <flux:error name="again" />
                        <div class="flex flex-wrap gap-2">
                            <flux:modal.trigger name="hold">
                                <flux:button variant="danger" icon="hand-raised" data-test="hold">{{ __('Cannot verify: hold the child') }}</flux:button>
                            </flux:modal.trigger>
                            @if ($this->canDecide())
                                <flux:modal.trigger name="decision">
                                    <flux:button icon="shield-check">{{ __('Head\'s decision') }}</flux:button>
                                </flux:modal.trigger>
                            @endif
                        </div>
                    </footer>
                </section>

                <flux:modal name="hold" class="md:w-[28rem]">
                    <form wire:submit="holdChild" class="flex flex-col gap-4">
                        <flux:heading size="lg">{{ __('Hold :child', ['child' => $student->first_name]) }}</flux:heading>
                        <flux:text>{{ __('Keep the child safe at school. The parents are told at once; a head decides what happens next.') }}</flux:text>
                        <flux:input wire:model="hold.name" :label="__('Who came to collect')" />
                        <flux:error name="hold_name" />
                        <flux:textarea wire:model="hold.notes" rows="2" :label="__('What happened (optional)')" :placeholder="__('e.g. Did not know the PIN; not on the list')" />
                        <div class="flex justify-end gap-2">
                            <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                            <flux:button type="submit" variant="danger">{{ __('Hold and tell the parents') }}</flux:button>
                        </div>
                    </form>
                </flux:modal>

                @if ($this->canDecide())
                    <flux:modal name="decision" class="md:w-[28rem]">
                        <form wire:submit="release('head_decision', 0)" class="flex flex-col gap-4">
                            <flux:heading size="lg">{{ __('Release on your decision') }}</flux:heading>
                            <flux:text>{{ __('Only after you have spoken with a parent. Restrictions still apply. Your name and reason are recorded and the parents are told.') }}</flux:text>
                            <flux:input wire:model="decision.name" :label="__('Who is collecting')" />
                            <flux:textarea wire:model="decision.reason" rows="2" :label="__('Why')" :placeholder="__('e.g. Mother phoned at 15:20 and confirmed her brother')" />
                            <flux:error name="reason" />
                            <div class="flex justify-end gap-2">
                                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                                <flux:button type="submit" variant="primary">{{ __('Release') }}</flux:button>
                            </div>
                        </form>
                    </flux:modal>
                @endif
            @endif
        </div>

        <aside class="flex flex-col gap-6">
            <section>
                <flux:heading>{{ __('Substitutes today') }}</flux:heading>
                @forelse ($this->substitutesToday as $sub)
                    <button type="button" wire:key="today-sub-{{ $sub->id }}" wire:click="choose({{ $sub->students->first()?->id }})" class="mt-2 block w-full rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-start text-sm dark:border-amber-800 dark:bg-amber-950/30" data-test="substitute-today">
                        <span class="font-medium">{{ $sub->name }}</span> {{ __('for') }} {{ $sub->students->pluck('first_name')->join(', ') }}
                    </button>
                @empty
                    <flux:text size="sm" class="mt-2">{{ __('None.') }}</flux:text>
                @endforelse
            </section>
            <section>
                <flux:heading>{{ __('Handovers today') }}</flux:heading>
                @forelse ($this->today as $pickup)
                    <div wire:key="today-{{ $pickup->id }}" class="mt-2 text-sm" data-test="today">
                        <span class="tabular-nums text-zinc-500">{{ $pickup->created_at->format('H:i') }}</span>
                        <span @class(['font-medium', 'text-red-700 dark:text-red-400' => $pickup->outcome === \App\Models\Pickup::HELD])>{{ $pickup->student->first_name }}</span>
                        {{ $pickup->outcome === \App\Models\Pickup::HELD ? __('held') : __('to :name', ['name' => $pickup->collector_name]) }}
                    </div>
                @empty
                    <flux:text size="sm" class="mt-2">{{ __('None yet.') }}</flux:text>
                @endforelse
            </section>
        </aside>
    </div>
</div>
