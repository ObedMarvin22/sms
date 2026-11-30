@php($classNames = $this->classes->pluck('name', 'id'))
<div class="flex max-w-5xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('School documents') }}</flux:heading>
            <flux:text>{{ __('Booklists, rules and uniform lists that parents can open in the app, for the whole school or chosen classes.') }}</flux:text>
        </div>
        @if ($this->canPublish())
            <flux:button wire:click="startCreate" variant="primary" icon="arrow-up-tray" data-test="add-document">{{ __('Publish a document') }}</flux:button>
        @endif
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Document') }}</flux:table.column>
            <flux:table.column>{{ __('For') }}</flux:table.column>
            <flux:table.column>{{ __('Published') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->documents as $document)
                <flux:table.row :key="'document-'.$document->id" data-test="document">
                    <flux:table.cell class="whitespace-normal">
                        <a href="{{ route('documents.file', ['document' => $document->id]) }}" target="_blank" rel="noopener" class="font-medium hover:underline">{{ $document->title }}</a>
                        @if ($document->description)<flux:text size="sm">{{ $document->description }}</flux:text>@endif
                        @if ($document->withdrawn_at)<flux:badge size="sm" color="zinc">{{ __('Withdrawn') }}</flux:badge>@endif
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-normal">
                        {{ $document->school_class_ids === null ? __('Whole school') : collect($document->school_class_ids)->map(fn ($id) => $classNames[$id] ?? null)->filter()->join(', ') }}
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">
                        {{ $document->created_at->format('j M Y') }}
                        <flux:text size="sm">{{ $document->uploader->name }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell class="text-end">
                        @if ($this->canPublish() && ! $document->withdrawn_at)
                            <flux:button size="sm" variant="ghost" wire:click="withdraw({{ $document->id }})" wire:confirm="{{ __('Withdraw this document? Parents will no longer see it.') }}">{{ __('Withdraw') }}</flux:button>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="4">{{ __('No documents yet. Publish the booklist, the school rules or the uniform list.') }}</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @if ($this->canPublish())
        <flux:modal name="document" class="md:w-[32rem]">
            <form wire:submit="publish" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('Publish a document') }}</flux:heading>
                <flux:input wire:model="form.title" :label="__('Title')" maxlength="120" :placeholder="__('e.g. Primary 4 booklist 2026/27')" />
                <flux:error name="title" />
                <flux:input wire:model="form.description" :label="__('Description (optional)')" maxlength="500" />
                <div>
                    <flux:label>{{ __('File') }}</flux:label>
                    <input type="file" wire:model="file" accept="application/pdf,image/jpeg,image/png,image/webp" class="mt-2 block w-full text-sm file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 dark:file:bg-zinc-800">
                    <flux:text size="sm" class="mt-1">{{ __('A PDF or photo, up to 5 MB.') }}</flux:text>
                    <flux:error name="file" />
                </div>
                <flux:checkbox.group wire:model="form.class_ids" :label="__('For which classes? Leave all unticked for the whole school.')" class="max-h-48 overflow-y-auto">
                    @foreach ($this->classes as $class)
                        <flux:checkbox :value="(string) $class->id" :label="$class->name" />
                    @endforeach
                </flux:checkbox.group>
                <flux:error name="class_ids" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Publish') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
