<div class="flex max-w-5xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Exeats') }}</flux:heading>
        <flux:text>{{ __('Requests from parents for boarders to leave school. A boarder leaves through the gate only on an approved exeat, with the person named on it.') }}</flux:text>
    </div>

    <div class="flex flex-wrap gap-2" role="tablist">
        @foreach (['pending' => __('To decide'), 'approved' => __('Approved'), 'out' => __('Out now'), 'past' => __('Past')] as $key => $label)
            <button type="button" wire:click="$set('show', '{{ $key }}')" role="tab" aria-selected="{{ $show === $key ? 'true' : 'false' }}"
                    @class(['rounded-lg px-3 py-1.5 text-sm font-medium ring-1', 'bg-zinc-900 text-white ring-zinc-900 dark:bg-white dark:text-zinc-900' => $show === $key, 'ring-zinc-200 hover:bg-zinc-50 dark:ring-zinc-700 dark:hover:bg-zinc-800' => $show !== $key])>
                {{ $label }}@if (isset($this->counts[$key]) && $this->counts[$key] > 0) <span class="ms-1 tabular-nums">{{ $this->counts[$key] }}</span>@endif
            </button>
        @endforeach
    </div>

    <div class="flex flex-col gap-3">
        @forelse ($this->exeats as $exeat)
            <article wire:key="exeat-{{ $exeat->id }}" @class(['rounded-xl border p-4', 'border-red-300 bg-red-50 dark:border-red-900 dark:bg-red-950/30' => $exeat->isOverdue(), 'border-zinc-200 dark:border-zinc-700' => ! $exeat->isOverdue()]) data-test="exeat">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium">{{ $exeat->student->full_name }} <span class="font-normal text-zinc-500">{{ $exeat->student->currentEnrolment?->stream->full_name }}</span></div>
                        <flux:text size="sm">{{ __(':from to :to, with :collector', ['from' => $exeat->leaves_at->format('D j M H:i'), 'to' => $exeat->returns_at->format('D j M H:i'), 'collector' => $exeat->collector_name]) }}</flux:text>
                        <p class="mt-1 text-sm">{{ $exeat->reason }}</p>
                        <flux:text size="sm">{{ __('Asked by :name, :date', ['name' => $exeat->guardian->name, 'date' => $exeat->created_at->format('j M')]) }}@if ($exeat->decider){{ __('; :status by :name', ['status' => strtolower($exeat->status->label()), 'name' => $exeat->decider->name]) }}@endif</flux:text>
                    </div>
                    @if ($exeat->isOverdue())
                        <flux:badge color="red">{{ __('Overdue back') }}</flux:badge>
                    @else
                        <flux:badge color="zinc">{{ $exeat->status->label() }}</flux:badge>
                    @endif
                </div>

                @if ($exeat->status === \App\Enums\ExeatStatus::Pending)
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <div class="min-w-64 flex-1"><flux:input wire:model="notes.{{ $exeat->id }}" size="sm" :placeholder="__('Note to the parent (needed to decline)')" /></div>
                        <flux:button size="sm" variant="primary" wire:click="decide({{ $exeat->id }}, true)" data-test="approve">{{ __('Approve') }}</flux:button>
                        <flux:button size="sm" variant="danger" wire:click="decide({{ $exeat->id }}, false)" data-test="decline">{{ __('Decline') }}</flux:button>
                    </div>
                    <flux:error name="notes.{{ $exeat->id }}" />
                @elseif ($exeat->status === \App\Enums\ExeatStatus::Out)
                    <div class="mt-3">
                        <flux:button size="sm" icon="arrow-uturn-left" wire:click="returned({{ $exeat->id }})" data-test="returned">{{ __('Back at school') }}</flux:button>
                    </div>
                @endif
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                <flux:text>{{ $show === 'pending' ? __('No exeat requests to decide.') : __('Nothing here.') }}</flux:text>
            </div>
        @endforelse
    </div>
</div>
