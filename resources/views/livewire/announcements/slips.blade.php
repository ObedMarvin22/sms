<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Permission slips') }}</flux:heading>
            <flux:text>{{ __('Ask parents to agree to a trip or activity. If there is a cost, agreeing adds it to the child\'s fees, to pay like any fee.') }}</flux:text>
        </div>
        @if ($this->streams->isNotEmpty())
            <flux:button wire:click="startCreate" variant="primary" icon="document-check" data-test="new-slip">{{ __('New permission slip') }}</flux:button>
        @endif
    </div>

    <div class="flex flex-col gap-3">
        @forelse ($this->slips as $slip)
            @php([$total, $agreed, $declined] = $this->tally($slip))
            <article wire:key="slip-{{ $slip->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="slip">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium">{{ $slip->title }}
                            @if ($slip->cost_pesewas)<span class="font-normal text-zinc-500">· {{ \App\Support\Money\Money::pesewas($slip->cost_pesewas)->format() }}</span>@endif
                        </div>
                        <flux:text size="sm">{{ __('Answers by :date · sent by :name', ['date' => $slip->answer_by->format('D j M'), 'name' => $slip->creator->name]) }}</flux:text>
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        <flux:badge color="green">{{ __(':n agreed', ['n' => $agreed]) }}</flux:badge>
                        <flux:badge color="red">{{ __(':n declined', ['n' => $declined]) }}</flux:badge>
                        <flux:badge color="zinc">{{ __(':n no answer', ['n' => max(0, $total - $agreed - $declined)]) }}</flux:badge>
                        @if ($slip->withdrawn_at)
                            <flux:badge color="zinc">{{ __('Withdrawn') }}</flux:badge>
                        @endif
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap gap-2">
                    <flux:button size="sm" variant="ghost" wire:click="$set('openId', {{ $openId === $slip->id ? 'null' : $slip->id }})">{{ $openId === $slip->id ? __('Hide answers') : __('Show answers') }}</flux:button>
                    @unless ($slip->withdrawn_at)
                        <flux:button size="sm" variant="ghost" wire:click="withdraw({{ $slip->id }})" wire:confirm="{{ __('Withdraw this slip? Parents can no longer answer.') }}">{{ __('Withdraw') }}</flux:button>
                    @endunless
                </div>
                @if ($openId === $slip->id)
                    <ul class="mt-2 grid gap-1 text-sm sm:grid-cols-2">
                        @forelse ($slip->answers->sortBy(fn ($a) => $a->student->first_name) as $answer)
                            <li>{{ $answer->student->full_name }}: <span @class(['font-medium', 'text-green-700 dark:text-green-400' => $answer->agreed, 'text-red-700 dark:text-red-400' => ! $answer->agreed])>{{ $answer->agreed ? __('agreed') : __('declined') }}</span></li>
                        @empty
                            <li class="text-zinc-500">{{ __('No answers yet.') }}</li>
                        @endforelse
                    </ul>
                @endif
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                <flux:text>{{ __('No permission slips yet.') }}</flux:text>
            </div>
        @endforelse
    </div>

    <flux:modal name="slip" class="md:w-[34rem]">
        <form wire:submit="send" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('New permission slip') }}</flux:heading>
            <flux:input wire:model="form.title" :label="__('Title')" maxlength="120" :placeholder="__('e.g. Trip to the Accra Zoo')" />
            <flux:error name="title" />
            <flux:textarea wire:model="form.details" rows="4" :label="__('Details')" :placeholder="__('When, where, what to bring')" />
            <flux:error name="details" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="form.answer_by" :label="__('Answer by')" />
                <flux:input wire:model="form.cost" :label="__('Cost per child (optional)')" placeholder="0.00" :description="__('In cedis. Added to fees when a parent agrees.')" />
            </div>
            <flux:error name="answer_by" />
            <flux:error name="cost" />
            <flux:checkbox.group wire:model="form.stream_ids" :label="__('Classes')" class="max-h-48 overflow-y-auto">
                @foreach ($this->streams as $stream)
                    <flux:checkbox :value="(string) $stream->id" :label="$stream->full_name" />
                @endforeach
            </flux:checkbox.group>
            <flux:error name="stream_ids" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Send') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
