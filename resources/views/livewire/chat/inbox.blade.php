@php
    $dayLabel = function (\Carbon\CarbonImmutable $at): string {
        $at = $at->setTimezone(config('app.timezone'));
        return match (true) {
            $at->isToday() => __('Today'),
            $at->isYesterday() => __('Yesterday'),
            $at->isSameYear(now()) => $at->format('l j F'),
            default => $at->format('j F Y'),
        };
    };
    $selected = $this->selected;
@endphp

<div class="flex max-w-6xl flex-col gap-6" wire:poll.{{ $threadId ? '12s' : '30s' }}="refresh">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Messages') }}</flux:heading>
            <flux:text>{{ __('Private conversations with the families of the children you teach. Messages are kept by the school and cannot be deleted.') }}</flux:text>
            @if ($this->staff)
                <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-zinc-500">
                    <span class="inline-flex items-center gap-1.5" data-test="quiet-hours">
                        <flux:icon.moon class="size-4" />
                        {{ __('Quiet hours: :hours', ['hours' => $this->quietHoursLabel()]) }}
                        <flux:link as="button" wire:click="editQuietHours" class="text-sm">{{ __('Change') }}</flux:link>
                    </span>
                    {{-- Web push for this browser (public/staff-sw.js). --}}
                    <span wire:ignore x-data="staffPush(@js(config('webpush.vapid.public_key')), @js(csrf_token()), @js(route('push.store')))" x-show="state !== 'unsupported'" x-cloak class="inline-flex items-center gap-1.5" data-test="staff-push">
                        <flux:icon.bell class="size-4" />
                        <span x-text="state === 'on' ? @js(__('Notifications on in this browser')) : state === 'blocked' ? @js(__('Notifications are blocked in this browser')) : @js(__('Get a notification for new messages'))"></span>
                        <button type="button" x-show="state === 'off'" x-on:click="turnOn" :disabled="busy" class="font-medium text-zinc-800 underline underline-offset-2 dark:text-white">{{ __('Turn on') }}</button>
                        <button type="button" x-show="state === 'on'" x-on:click="turnOff" :disabled="busy" class="font-medium text-zinc-800 underline underline-offset-2 dark:text-white">{{ __('Turn off') }}</button>
                    </span>
                </div>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canMessageClass)
                <flux:button :href="route('announcements.index', ['new' => 1])" icon="megaphone" data-test="message-class">{{ __('Message the class') }}</flux:button>
            @endif
            @if ($this->staff)
                <flux:button wire:click="startNew" variant="primary" icon="pencil-square" data-test="new-conversation">{{ __('New message') }}</flux:button>
            @endif
        </div>
    </div>

    @if (! $this->staff)
        <flux:callout icon="information-circle">
            <flux:callout.text>{{ __('Messages are for teachers. Your login is not linked to an active staff record that may message parents.') }}</flux:callout.text>
        </flux:callout>
    @else
        <div class="grid h-[calc(100dvh-14rem)] min-h-[30rem] grid-cols-1 overflow-hidden rounded-xl border border-zinc-200 bg-white lg:grid-cols-[20rem_minmax(0,1fr)] dark:border-zinc-700 dark:bg-zinc-900">
            {{-- The conversations --}}
            <aside @class(['flex min-h-0 min-w-0 flex-col border-zinc-200 lg:border-e dark:border-zinc-700', 'hidden lg:flex' => $selected]) data-test="thread-list">
                <div class="border-b border-zinc-200 p-3 dark:border-zinc-700">
                    <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" size="sm" :placeholder="__('Search by child or parent')" clearable />
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto">
                    @forelse ($this->threads as $thread)
                        <button type="button" wire:key="thread-{{ $thread->id }}" wire:click="select({{ $thread->id }})" data-test="thread"
                                @class([
                                    'flex w-full items-start gap-3 border-b border-zinc-100 px-4 py-3 text-start transition hover:bg-zinc-50 focus-visible:bg-zinc-50 focus-visible:outline-none dark:border-zinc-800 dark:hover:bg-zinc-800/60 dark:focus-visible:bg-zinc-800/60',
                                    'bg-accent/5 dark:bg-accent/10' => $threadId === $thread->id,
                                ])>
                            <flux:avatar size="sm" :name="$thread->guardian->name" />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span @class(['truncate text-sm', 'font-semibold text-zinc-900 dark:text-white' => $thread->unread_count > 0, 'font-medium text-zinc-800 dark:text-zinc-200' => $thread->unread_count === 0])>{{ $thread->guardian->name }}</span>
                                    <span class="shrink-0 text-xs text-zinc-500">{{ $thread->last_message_at?->isToday() ? $thread->last_message_at->format('H:i') : $thread->last_message_at?->format('j M') }}</span>
                                </div>
                                <div class="truncate text-xs text-zinc-500">
                                    {{ __('About :child', ['child' => $thread->student->first_name]) }}@if ($thread->student->currentEnrolment), {{ $thread->student->currentEnrolment->stream->full_name }}@endif
                                </div>
                                <div class="mt-0.5 flex items-center gap-2">
                                    <span @class(['line-clamp-1 flex-1 text-sm', 'text-zinc-800 dark:text-zinc-200' => $thread->unread_count > 0, 'text-zinc-500' => $thread->unread_count === 0])>
                                        @if ($thread->last_sender === \App\Enums\ChatSide::Staff->value){{ __('You:') }} @endif{{ $thread->last_body !== '' ? $thread->last_body : __('Sent an attachment') }}
                                    </span>
                                    @if ($thread->unread_count > 0)
                                        <span class="inline-flex min-w-5 shrink-0 items-center justify-center rounded-full bg-accent px-1.5 text-[11px] font-semibold leading-5 text-accent-foreground" data-test="unread">{{ $thread->unread_count }}</span>
                                    @endif
                                </div>
                            </div>
                        </button>
                    @empty
                        <div class="flex h-full flex-col items-center justify-center gap-2 p-8 text-center">
                            <flux:icon.chat-bubble-left-right class="size-8 text-zinc-300 dark:text-zinc-600" />
                            <flux:text>{{ $search !== '' ? __('No conversations match ":search".', ['search' => $search]) : __('No conversations yet. Parents can message you from the parent app, or start one with New message.') }}</flux:text>
                        </div>
                    @endforelse
                </div>
            </aside>

            {{-- The open conversation --}}
            <section @class(['min-h-0 min-w-0 flex-col', 'flex' => $selected, 'hidden lg:flex' => ! $selected])>
                @if ($selected)
                    <header class="flex items-center gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                        <flux:button wire:click="back" icon="arrow-left" variant="ghost" size="sm" class="lg:hidden" :aria-label="__('Back to conversations')" />
                        <flux:avatar size="sm" :name="$selected->guardian->name" />
                        <div class="min-w-0">
                            <div class="truncate font-medium text-zinc-900 dark:text-white" data-test="conversation-with">
                                {{ $selected->guardian->name }}@if ($this->link)<span class="font-normal text-zinc-500">, {{ \Illuminate\Support\Str::lower($this->link->relationship->label()) }} of {{ $selected->student->full_name }}</span>@endif
                            </div>
                            <div class="truncate text-xs text-zinc-500">
                                {{ $selected->student->currentEnrolment?->stream->full_name ?? __('Not in a class this year') }}
                            </div>
                        </div>
                        <div class="ms-auto flex shrink-0 items-center gap-1">
                            <flux:button size="sm" :variant="$showContext ? 'filled' : 'ghost'" icon="identification" wire:click="toggleContext" data-test="toggle-context">
                                <span class="hidden sm:inline">{{ __('About :child', ['child' => $selected->student->first_name]) }}</span>
                            </flux:button>
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-vertical" :aria-label="__('More')" />
                                <flux:menu>
                                    <flux:menu.item icon="flag" wire:click="startReport" data-test="report">{{ __('Report this conversation') }}</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    </header>

                    @if ($this->context)
                        @php($context = $this->context)
                        <div class="grid grid-cols-1 gap-4 border-b border-zinc-200 bg-zinc-50 px-4 py-3 text-sm sm:grid-cols-2 dark:border-zinc-700 dark:bg-zinc-800/40" data-test="context">
                            <div class="min-w-0">
                                <div class="mb-1.5 text-xs font-medium text-zinc-500">{{ __('Attendance this term') }}@if ($context['term']) ({{ $context['term'] }})@endif</div>
                                @if ($context['attendance'] && $context['attendance']['total'] > 0)
                                    <div class="font-medium">{{ __(':present of :total days present', $context['attendance']) }}</div>
                                    <div class="mt-1.5 flex flex-wrap gap-1">
                                        @foreach ($context['days'] as $day)
                                            <span @class([
                                                'rounded px-1.5 py-0.5 text-xs',
                                                'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200' => $day['status'] === 'present',
                                                'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200' => $day['status'] === 'late',
                                                'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200' => $day['status'] === 'absent',
                                                'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200' => $day['status'] === 'excused',
                                            ]) title="{{ $day['label'] }}">{{ $day['date'] }}: {{ $day['label'] }}</span>
                                        @endforeach
                                    </div>
                                @else
                                    <flux:text size="sm">{{ __('No registers taken yet this term.') }}</flux:text>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="mb-1.5 text-xs font-medium text-zinc-500">{{ __('Recent marks') }}</div>
                                @forelse ($context['marks'] as $mark)
                                    <div class="flex justify-between gap-2">
                                        <span class="truncate">{{ $mark['subject'] }}: {{ $mark['task'] }} <span class="text-zinc-500">{{ $mark['date'] }}</span></span>
                                        <span class="shrink-0 font-medium tabular-nums">{{ $mark['mark'] }}</span>
                                    </div>
                                @empty
                                    <flux:text size="sm">{{ __('No marks yet this term.') }}</flux:text>
                                @endforelse
                            </div>
                            @if ($context['homework'] !== [])
                                <div class="min-w-0 sm:col-span-2">
                                    <div class="mb-1.5 text-xs font-medium text-zinc-500">{{ __('Latest homework') }}</div>
                                    @foreach ($context['homework'] as $homework)
                                        <div class="truncate">{{ $homework['subject'] }}: {{ $homework['title'] }}@if ($homework['due']) <span class="text-zinc-500">{{ __('due :date', ['date' => $homework['due']]) }}</span>@endif</div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4"
                         x-data="{ atBottom: true }"
                         x-init="$el.scrollTop = $el.scrollHeight; new MutationObserver(() => { if (atBottom) $el.scrollTop = $el.scrollHeight }).observe($el, { childList: true, subtree: true })"
                         x-on:scroll.debounce.50ms="atBottom = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 80"
                         data-test="messages">
                        @if ($this->hasEarlier)
                            <div class="mb-4 text-center">
                                <flux:button wire:click="loadEarlier" size="xs" variant="subtle">{{ __('Show earlier messages') }}</flux:button>
                            </div>
                        @endif

                        @php($previousDay = null)
                        @php($lastOwn = collect($this->messages)->last(fn ($m) => $m->sender === \App\Enums\ChatSide::Staff))
                        @forelse ($this->messages as $message)
                            @php($day = $dayLabel($message->created_at))
                            @if ($day !== $previousDay)
                                <div class="my-3 flex items-center gap-3 text-xs text-zinc-500" wire:key="day-{{ $message->id }}">
                                    <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-700"></span>{{ $day }}<span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-700"></span>
                                </div>
                                @php($previousDay = $day)
                            @endif
                            @php($own = $message->sender === \App\Enums\ChatSide::Staff)
                            <div wire:key="message-{{ $message->id }}" @class(['mb-2 flex flex-col', 'items-end' => $own, 'items-start' => ! $own]) data-test="message">
                                @if ($message->attachmentKind() === 'image')
                                    <a href="{{ route('messages.attachment', ['message' => $message->id]) }}" target="_blank" rel="noopener" class="mb-1 block overflow-hidden rounded-2xl ring-1 ring-zinc-200 dark:ring-zinc-700" data-test="attachment">
                                        <img src="{{ route('messages.attachment', ['message' => $message->id]) }}" alt="{{ __('Photo: :name', ['name' => $message->attachment_name]) }}" class="max-h-64 max-w-64 object-cover" loading="lazy">
                                    </a>
                                @elseif ($message->attachmentKind() === 'pdf')
                                    <a href="{{ route('messages.attachment', ['message' => $message->id]) }}" class="mb-1 flex max-w-72 items-center gap-3 rounded-2xl bg-white px-3 py-2.5 text-sm ring-1 ring-zinc-200 hover:bg-zinc-50 dark:bg-zinc-900 dark:ring-zinc-700 dark:hover:bg-zinc-800" data-test="attachment">
                                        <flux:icon.document-text class="size-6 shrink-0 text-red-600" />
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium text-zinc-900 dark:text-white">{{ $message->attachment_name }}</span>
                                            <span class="text-xs text-zinc-500">{{ __('PDF, :size', ['size' => \Illuminate\Support\Number::fileSize((int) $message->attachment_size, 1)]) }}</span>
                                        </span>
                                    </a>
                                @endif
                                @if ($message->body !== '')
                                    <div @class([
                                        'max-w-[85%] whitespace-pre-line break-words rounded-2xl px-3.5 py-2 text-sm sm:max-w-[70%]',
                                        'rounded-br-md bg-accent text-accent-foreground' => $own,
                                        'rounded-bl-md bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100' => ! $own,
                                    ])>{{ $message->body }}</div>
                                @endif
                                <div class="mt-0.5 px-1 text-[11px] text-zinc-500">
                                    {{ $message->created_at->setTimezone(config('app.timezone'))->format('H:i') }}
                                    @if ($own && $lastOwn?->is($message) && $message->isSeenIn($selected))
                                        · <span data-test="seen">{{ __('Seen') }}</span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="flex h-full items-center justify-center text-center">
                                <flux:text>{{ __('Write the first message to :name about :child.', ['name' => $selected->guardian->name, 'child' => $selected->student->first_name]) }}</flux:text>
                            </div>
                        @endforelse
                    </div>

                    @if ($this->isOpen)
                        <form wire:submit="send" class="border-t border-zinc-200 p-3 dark:border-zinc-700">
                            @if ($file)
                                <div class="mb-2 flex items-center gap-2 rounded-lg bg-zinc-100 px-3 py-2 text-sm dark:bg-zinc-800" data-test="chosen-file">
                                    <flux:icon.paper-clip class="size-4 shrink-0 text-zinc-500" />
                                    <span class="min-w-0 flex-1 truncate">{{ $file->getClientOriginalName() }}</span>
                                    <flux:button wire:click="removeFile" size="xs" variant="ghost" icon="x-mark" :aria-label="__('Remove the file')" />
                                </div>
                            @endif
                            <flux:error name="file" class="mb-2" />
                            <div class="flex items-end gap-2">
                                <label class="inline-flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 focus-within:ring-2 focus-within:ring-accent dark:hover:bg-zinc-800 dark:hover:text-white" title="{{ __('Attach a photo or PDF (up to 5 MB)') }}">
                                    <input type="file" wire:model="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only" data-test="attach">
                                    <flux:icon.paper-clip class="size-5" wire:loading.remove wire:target="file" />
                                    <flux:icon.loading class="size-5" wire:loading wire:target="file" />
                                    <span class="sr-only">{{ __('Attach a photo or PDF') }}</span>
                                </label>
                                <flux:textarea wire:model="body" rows="auto" resize="none" class="max-h-40" maxlength="{{ \App\Models\ChatMessage::MAX_LENGTH }}"
                                               :placeholder="__('Write a message')" :aria-label="__('Message')" data-test="reply"
                                               x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send() }" />
                                <flux:button type="submit" variant="primary" icon="paper-airplane" :aria-label="__('Send')" data-test="send" />
                            </div>
                            <flux:error name="body" />
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                <flux:checkbox wire:model="urgent" data-test="urgent"
                                               :label="__('Urgent: text the parent if it is unread after :minutes minutes', ['minutes' => $this->urgentMinutes()])" />
                                <flux:text size="sm" class="hidden sm:block">{{ __('Enter sends; Shift + Enter starts a new line.') }}</flux:text>
                            </div>
                        </form>
                    @else
                        <div class="border-t border-zinc-200 p-3 dark:border-zinc-700">
                            <flux:callout icon="lock-closed" variant="secondary" data-test="closed">
                                <flux:callout.text>{{ __('This conversation is closed: you no longer teach this child, or the family no longer has access. You can still read it.') }}</flux:callout.text>
                            </flux:callout>
                        </div>
                    @endif
                @else
                    <div class="flex h-full flex-col items-center justify-center gap-2 p-8 text-center">
                        <flux:icon.chat-bubble-left-right class="size-10 text-zinc-300 dark:text-zinc-600" />
                        <flux:heading>{{ __('Choose a conversation') }}</flux:heading>
                        <flux:text>{{ __('Parents see your name only. Phone numbers and emails are never shared.') }}</flux:text>
                    </div>
                @endif
            </section>
        </div>

        <flux:modal name="report" class="md:w-[28rem]">
            <form wire:submit="report" class="flex flex-col gap-4">
                <div>
                    <flux:heading size="lg">{{ __('Report this conversation') }}</flux:heading>
                    <flux:text>{{ __('The head or an administrator will read it and decide what to do. The parent is not told that you reported it.') }}</flux:text>
                </div>
                <flux:textarea wire:model="reportReason" rows="3" :label="__('What is wrong?')" maxlength="1000" data-test="report-reason" />
                <flux:error name="reason" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">{{ __('Report') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="quiet-hours" class="md:w-[28rem]">
            <form wire:submit="saveQuietHours" class="flex flex-col gap-4">
                <div>
                    <flux:heading size="lg">{{ __('Quiet hours') }}</flux:heading>
                    <flux:text>{{ __('Parents can still write, and their messages wait in your inbox. You get no notification or email until your quiet hours end.') }}</flux:text>
                </div>
                <flux:radio.group wire:model.live="quiet.own">
                    <flux:radio :value="false" :label="__('Use the school\'s quiet hours')" />
                    <flux:radio :value="true" :label="__('Set my own')" />
                </flux:radio.group>
                @if ($quiet['own'])
                    <div class="grid grid-cols-2 gap-3">
                        <flux:input type="time" wire:model="quiet.start" :label="__('From')" />
                        <flux:input type="time" wire:model="quiet.end" :label="__('Until')" />
                    </div>
                    <flux:checkbox wire:model="quiet.weekends" :label="__('Quiet all weekend')" />
                @endif
                <flux:error name="quiet" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="new-conversation" class="md:w-[32rem]" wire:close="stopPicking">
            <div class="flex flex-col gap-4">
                <div>
                    <flux:heading size="lg">{{ __('New message') }}</flux:heading>
                    <flux:text>{{ __('Choose a child you teach, then the parent to write to.') }}</flux:text>
                </div>
                <flux:input wire:model.live.debounce.300ms="childSearch" icon="magnifying-glass" :placeholder="__('Search your pupils')" data-test="child-search" />
                <div class="flex max-h-96 flex-col divide-y divide-zinc-100 overflow-y-auto dark:divide-zinc-800">
                    @forelse ($this->candidates as $student)
                        <div wire:key="candidate-{{ $student->id }}" class="py-3">
                            <div class="text-sm font-medium">{{ $student->full_name }}
                                <span class="font-normal text-zinc-500">{{ $student->currentEnrolment?->stream->full_name }}</span>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @forelse ($this->messageableLinks($student) as $link)
                                    <flux:button size="sm" wire:click="openWith({{ $student->id }}, {{ $link->guardian_id }})" data-test="message-guardian">
                                        {{ $link->guardian->name }} <span class="text-zinc-500">({{ \Illuminate\Support\Str::lower($link->relationship->label()) }})</span>
                                    </flux:button>
                                @empty
                                    <flux:text size="sm">{{ __('No parent on file who can use the parent app.') }}</flux:text>
                                @endforelse
                            </div>
                        </div>
                    @empty
                        <flux:text class="py-4">{{ $childSearch !== '' ? __('None of your pupils match ":search".', ['search' => $childSearch]) : __('You have no pupils this year.') }}</flux:text>
                    @endforelse
                </div>
            </div>
        </flux:modal>
    @endif
</div>
