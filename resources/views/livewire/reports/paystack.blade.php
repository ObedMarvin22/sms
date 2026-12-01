<div class="flex max-w-5xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Paystack checks') }}</flux:heading>
        <flux:text>{{ __('Every night the app compares online payments with Paystack. Anything that does not match is listed here for you to check and resolve. Resolving only records your note: make any payment or reversal on the Payments screen first.') }}</flux:text>
        @if ($this->lastCheck)
            <flux:text size="sm" class="mt-1">{{ __('Last nightly check: :when. :what', ['when' => $this->lastCheck->created_at->format('j M Y H:i'), 'what' => $this->lastCheck->description]) }}</flux:text>
        @endif
    </div>

    <section class="flex flex-col gap-3">
        <flux:heading size="lg">{{ __('Needs attention') }} @if ($this->open->isNotEmpty())<flux:badge color="amber" size="sm">{{ $this->open->count() }}</flux:badge>@endif</flux:heading>
        @forelse ($this->open as $t)
            <article wire:key="open-{{ $t->id }}" class="rounded-xl border border-amber-300 bg-amber-50/50 p-4 dark:border-amber-900 dark:bg-amber-950/20" data-test="attention">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="font-medium">{{ $t->student->full_name }} · {{ $t->total->format() }}</div>
                        <flux:text size="sm" class="font-mono">{{ $t->reference }} · {{ $t->created_at->format('j M Y H:i') }}@if ($t->payment) · {{ __('receipt :no', ['no' => $t->payment->receipt_number]) }}@endif</flux:text>
                    </div>
                    <flux:badge size="sm" color="amber">{{ ucfirst($t->status->value) }}</flux:badge>
                </div>
                <p class="mt-2 text-sm">{{ $t->attention }}</p>
                @if ($this->canResolve())
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <div class="min-w-72 flex-1"><flux:input size="sm" wire:model="notes.{{ $t->id }}" :placeholder="__('What was done?')" /></div>
                        <flux:button size="sm" variant="primary" wire:click="resolve({{ $t->id }})" data-test="resolve">{{ __('Mark resolved') }}</flux:button>
                    </div>
                    <flux:error name="notes.{{ $t->id }}" />
                @endif
            </article>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                <flux:text>{{ __('Nothing needs attention. Online payments match Paystack.') }}</flux:text>
            </div>
        @endforelse
    </section>

    @if ($this->resolved->isNotEmpty())
        <section>
            <flux:heading size="lg" class="mb-2">{{ __('Resolved recently') }}</flux:heading>
            <flux:table>
                <flux:table.rows>
                    @foreach ($this->resolved as $t)
                        <flux:table.row :key="'r-'.$t->id">
                            <flux:table.cell class="whitespace-normal">
                                <div>{{ $t->student->full_name }} · {{ $t->total->format() }} <span class="font-mono text-xs text-zinc-500">{{ $t->reference }}</span></div>
                                <flux:text size="sm">{{ $t->attention }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell class="whitespace-normal"><span class="text-sm">{{ $t->resolution }}</span><flux:text size="sm">{{ $t->resolved_at?->format('j M Y') }}</flux:text></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </section>
    @endif

    <section>
        <flux:heading size="lg" class="mb-1">{{ __('Started but not finished') }}</flux:heading>
        <flux:text size="sm" class="mb-2">{{ __('Payments parents started over a day ago but did not complete at Paystack. Nothing was charged; this is for information.') }}</flux:text>
        @forelse ($this->abandoned as $t)
            <div wire:key="a-{{ $t->id }}" class="text-sm">{{ $t->created_at->format('j M H:i') }} · {{ $t->student->full_name }} · {{ $t->total->format() }}</div>
        @empty
            <flux:text size="sm">{{ __('None in the last 30 days.') }}</flux:text>
        @endforelse
    </section>
</div>
