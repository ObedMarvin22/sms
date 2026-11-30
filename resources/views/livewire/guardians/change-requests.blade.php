<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Change requests') }}</flux:heading>
            <flux:text>{{ __('Parents ask from the app to update their contact details, or a child\'s emergency contacts and medical notes. Nothing changes until you approve.') }}</flux:text>
        </div>
        <flux:switch wire:model.live="showDecided" :label="__('Show decided')" align="left" />
    </div>

    @forelse ($this->requests as $request)
        <article wire:key="request-{{ $request->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="change-request">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="font-medium">
                        {{ match ($request->kind) { 'contact' => __('Contact details'), 'emergency' => __('Emergency contacts'), default => __('Allergies and medical notes') } }}
                        @if ($request->student)<span class="font-normal text-zinc-500">{{ __('for :child', ['child' => $request->student->full_name]) }}</span>@endif
                    </div>
                    <flux:text size="sm">{{ __('Asked by :name, :date', ['name' => $request->guardian->name, 'date' => $request->created_at->format('j M Y H:i')]) }}</flux:text>
                </div>
                @if ($request->status !== 'pending')
                    <flux:badge size="sm" :color="$request->status === 'approved' ? 'green' : 'zinc'">{{ ucfirst($request->status) }}@if ($request->decider) · {{ $request->decider->name }}@endif</flux:badge>
                @endif
            </div>

            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs text-zinc-500"><th class="pe-4 font-medium"></th><th class="pe-4 font-medium">{{ __('On file now') }}</th><th class="font-medium">{{ __('Asked for') }}</th></tr></thead>
                    <tbody>
                        @foreach ($this->rows($request) as $label => [$now, $asked])
                            <tr class="align-top"><td class="py-1 pe-4 text-zinc-500">{{ $label }}</td><td class="py-1 pe-4 whitespace-pre-line">{{ $now }}</td><td class="py-1 font-medium whitespace-pre-line">{{ $asked }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($request->status === 'pending')
                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <div class="min-w-64 flex-1"><flux:input size="sm" wire:model="notes.{{ $request->id }}" :placeholder="__('Note to the parent (needed to decline)')" /></div>
                    <flux:button size="sm" variant="primary" wire:click="decide({{ $request->id }}, true)" data-test="approve">{{ __('Approve') }}</flux:button>
                    <flux:button size="sm" variant="danger" wire:click="decide({{ $request->id }}, false)">{{ __('Decline') }}</flux:button>
                </div>
                <flux:error name="notes.{{ $request->id }}" />
            @elseif ($request->note)
                <flux:text size="sm" class="mt-2">{{ $request->note }}</flux:text>
            @endif
        </article>
    @empty
        <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
            <flux:text>{{ __('No change requests waiting.') }}</flux:text>
        </div>
    @endforelse
</div>
