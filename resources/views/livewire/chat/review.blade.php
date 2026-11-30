<div class="flex max-w-6xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Message review') }}</flux:heading>
        <flux:text>{{ __('Parent–teacher conversations are private. You can read one only when it has been reported, or after a complaint you record here. Every opening is logged with your name and reason.') }}</flux:text>
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
        <div class="flex min-w-0 flex-col gap-6">
            {{-- Reports --}}
            <section class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-3">
                    <flux:heading size="lg">{{ __('Reported conversations') }}</flux:heading>
                    <flux:switch wire:model.live="showResolved" :label="__('Show closed')" align="left" />
                </div>
                @forelse ($this->reports as $report)
                    <div wire:key="report-{{ $report->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="report">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-medium">{{ $report->thread->guardian->name }} <span class="text-zinc-500">{{ __('and') }}</span> {{ $report->thread->staff->full_name }}</div>
                                <div class="text-sm text-zinc-500">{{ __('About :child', ['child' => $report->thread->student->full_name]) }}</div>
                            </div>
                            @if ($report->resolved_at)
                                <flux:badge size="sm" color="zinc">{{ __('Closed') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="red">{{ __('Open') }}</flux:badge>
                            @endif
                        </div>
                        <p class="mt-3 text-sm whitespace-pre-line">{{ $report->reason }}</p>
                        <flux:text size="sm" class="mt-2">
                            {{ __('Reported by the :side (:name), :when', ['side' => $report->side === \App\Enums\ChatSide::Guardian ? __('parent') : __('teacher'), 'name' => $report->reporter->name, 'when' => $report->created_at->format('j M Y H:i')]) }}
                        </flux:text>
                        @if ($report->resolved_at)
                            <flux:text size="sm" class="mt-1">{{ __('Closed by :name, :when: :note', ['name' => $report->resolver?->name, 'when' => $report->resolved_at->format('j M Y'), 'note' => $report->resolution]) }}</flux:text>
                        @else
                            <flux:button size="sm" class="mt-3" wire:click="openReported({{ $report->chat_thread_id }})" icon="eye" data-test="review-reported">{{ __('Read the conversation') }}</flux:button>
                        @endif
                    </div>
                @empty
                    <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                        <flux:text>{{ $showResolved ? __('No reports yet.') : __('No open reports. When a parent or teacher reports a conversation, it appears here.') }}</flux:text>
                    </div>
                @endforelse
            </section>

            {{-- After a complaint --}}
            <section class="flex flex-col gap-3">
                <flux:heading size="lg">{{ __('After a complaint') }}</flux:heading>
                <flux:input wire:model.live.debounce.400ms="childSearch" icon="magnifying-glass" :placeholder="__('Search by the child\'s name')" data-test="complaint-search" />
                @foreach ($this->lookup as $thread)
                    <div wire:key="lookup-{{ $thread->id }}" class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                        <div class="min-w-0">
                            <div class="truncate">{{ $thread->guardian->name }} <span class="text-zinc-500">{{ __('and') }}</span> {{ $thread->staff->full_name }}</div>
                            <div class="text-xs text-zinc-500">{{ __('About :child, last message :when', ['child' => $thread->student->full_name, 'when' => $thread->last_message_at?->format('j M Y')]) }}</div>
                        </div>
                        <flux:button size="sm" variant="ghost" wire:click="askComplaint({{ $thread->id }})" data-test="open-after-complaint">{{ __('Open…') }}</flux:button>
                    </div>
                @endforeach
                @if (mb_strlen(trim($childSearch)) >= 2 && $this->lookup->isEmpty())
                    <flux:text size="sm">{{ __('No conversations about a child matching ":search".', ['search' => $childSearch]) }}</flux:text>
                @endif
            </section>
        </div>

        {{-- The opened conversation, read only --}}
        <section class="min-w-0 rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="reviewed-thread">
            @if ($this->opened)
                @php($thread = $this->opened)
                <header class="flex items-start justify-between gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                    <div class="min-w-0">
                        <div class="font-medium">{{ $thread->guardian->name }} <span class="text-zinc-500">{{ __('and') }}</span> {{ $thread->staff->full_name }}</div>
                        <div class="text-xs text-zinc-500">{{ __('About :child. Read only; this opening is logged.', ['child' => $thread->student->full_name]) }}</div>
                    </div>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="close" :aria-label="__('Close')" />
                </header>
                <div class="max-h-[32rem] overflow-y-auto px-4 py-4">
                    @foreach ($this->messages as $message)
                        @php($fromStaff = $message->sender === \App\Enums\ChatSide::Staff)
                        <div wire:key="reviewed-{{ $message->id }}" class="mb-3">
                            <div class="text-xs text-zinc-500">
                                {{ $fromStaff ? $thread->staff->full_name : $thread->guardian->name }} · {{ $message->created_at->format('j M Y H:i') }}
                                @if ($message->urgent) <flux:badge size="sm" color="amber" inset="top bottom">{{ __('Urgent') }}</flux:badge> @endif
                            </div>
                            @if ($message->attachmentKind())
                                <a href="{{ route('messages.review.attachment', ['message' => $message->id]) }}" target="_blank" rel="noopener" class="text-sm text-zinc-800 underline underline-offset-2 dark:text-white">
                                    {{ $message->attachmentKind() === 'image' ? __('Photo: :name', ['name' => $message->attachment_name]) : __('PDF: :name', ['name' => $message->attachment_name]) }}
                                </a>
                            @endif
                            @if ($message->body !== '')
                                <p class="text-sm whitespace-pre-line">{{ $message->body }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
                @foreach ($this->openedReports as $report)
                    <form wire:key="resolve-{{ $report->id }}" wire:submit="resolve({{ $report->id }})" class="border-t border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:textarea wire:model="resolution.{{ $report->id }}" rows="2" :label="__('Close the report: what was done?')" data-test="resolution" />
                        <flux:error name="resolution.{{ $report->id }}" />
                        <flux:button type="submit" size="sm" class="mt-2">{{ __('Close report') }}</flux:button>
                    </form>
                @endforeach
            @else
                <div class="flex h-full min-h-48 items-center justify-center p-8 text-center">
                    <flux:text>{{ __('Open a reported conversation, or one you need to follow up after a complaint.') }}</flux:text>
                </div>
            @endif
        </section>
    </div>

    <flux:modal name="complaint" class="md:w-[30rem]">
        <form wire:submit="openAfterComplaint" class="flex flex-col gap-4">
            <div>
                <flux:heading size="lg">{{ __('Open after a complaint') }}</flux:heading>
                <flux:text>{{ __('Record the complaint you are following up. It is logged with your name each time you open the conversation.') }}</flux:text>
            </div>
            <flux:textarea wire:model="complaint" rows="3" :label="__('Complaint')" :placeholder="__('e.g. Mrs Owusu phoned on 28 Oct about a teacher\'s message on 27 Oct')" data-test="complaint" />
            <flux:error name="complaint" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Open and log') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
