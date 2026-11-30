<div class="flex max-w-5xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Homework') }}</flux:heading>
        <flux:text>{{ __('Homework you set appears straight away in the parent app, under each child. Families who turned on notices also get a summary at 17:00.') }}</flux:text>
    </div>

    @if ($this->classes->isEmpty())
        <flux:callout icon="information-circle">
            <flux:callout.text>{{ __('You can set homework for the classes and subjects you teach, and for every subject of a class you are class teacher of. You have none this year.') }}</flux:callout.text>
        </flux:callout>
    @elseif (! $this->term)
        <flux:callout icon="information-circle">
            <flux:callout.text>{{ __('There is no current term, so homework cannot be set yet.') }}</flux:callout.text>
        </flux:callout>
    @else
        <div class="sm:max-w-md">
            <flux:select wire:model.live="pair" :label="__('Class and subject')" data-test="class-select">
                @foreach ($this->classes as $key => $entry)
                    <flux:select.option :value="$key">{{ $entry['label'] }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,22rem)]">
            {{-- This term's homework for the class and subject --}}
            <section class="flex min-w-0 flex-col gap-3">
                <flux:heading size="lg">{{ __(':term so far', ['term' => $this->term->name]) }}</flux:heading>
                @forelse ($this->homework as $item)
                    <article wire:key="homework-{{ $item->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="homework">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-medium text-zinc-900 dark:text-white">{{ $item->title }}</div>
                                <flux:text size="sm">
                                    {{ __('Set :date by :name', ['date' => $item->created_at->format('D j M'), 'name' => $item->setter->name]) }}@if ($item->due_on){{ __(', due :date', ['date' => $item->due_on->format('D j M')]) }}@endif
                                </flux:text>
                            </div>
                            <div class="flex shrink-0 gap-1">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit({{ $item->id }})" :aria-label="__('Change')" />
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $item->id }})"
                                             wire:confirm="{{ __('Remove this homework? Parents will no longer see it.') }}" :aria-label="__('Remove')" />
                            </div>
                        </div>
                        @if ($item->details)
                            <p class="mt-2 text-sm whitespace-pre-line">{{ $item->details }}</p>
                        @endif
                        @if ($item->attachmentKind())
                            <a href="{{ route('homework.file', ['homework' => $item->id]) }}" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1.5 text-sm text-zinc-700 underline underline-offset-2 dark:text-zinc-200">
                                <flux:icon.paper-clip class="size-4" /> {{ $item->attachment_name }}
                            </a>
                        @endif
                    </article>
                @empty
                    <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                        <flux:text>{{ __('No homework set for this class and subject this term yet.') }}</flux:text>
                    </div>
                @endforelse
            </section>

            {{-- Set or change homework --}}
            <form wire:submit="save" class="flex flex-col gap-4 self-start rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="homework-form">
                <flux:heading size="lg">{{ $editingId ? __('Change homework') : __('Set homework') }}</flux:heading>
                <flux:input wire:model="form.title" :label="__('Title')" maxlength="120" :placeholder="__('e.g. Fractions, page 24')" />
                <flux:error name="title" />
                <flux:textarea wire:model="form.details" :label="__('Details (optional)')" rows="4" maxlength="3000" :placeholder="__('What to do and what to bring back')" />
                <flux:error name="details" />
                <flux:input type="date" wire:model="form.due_on" :label="__('Due (optional)')" />
                <flux:error name="due_on" />
                <div>
                    <flux:label>{{ __('File (optional)') }}</flux:label>
                    <input type="file" wire:model="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="mt-2 block w-full text-sm text-zinc-600 file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 file:text-sm file:font-medium dark:text-zinc-300 dark:file:bg-zinc-800">
                    <flux:text size="sm" class="mt-1">{{ __('A photo or PDF, up to 5 MB.') }}</flux:text>
                    <flux:error name="file" />
                </div>
                <div class="flex gap-2">
                    <flux:button type="submit" variant="primary">{{ $editingId ? __('Save changes') : __('Set homework') }}</flux:button>
                    @if ($editingId)
                        <flux:button wire:click="cancel" variant="ghost">{{ __('Cancel') }}</flux:button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</div>
