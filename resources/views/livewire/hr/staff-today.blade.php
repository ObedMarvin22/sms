@php
    $board = $this->board();
    $counts = collect($board)->countBy('state');
    $date = $this->date();
    $isToday = $date->isToday();
    $states = [
        'in' => ['label' => __('In'), 'icon' => 'check-circle', 'tone' => 'text-green-700 dark:text-green-400'],
        'late' => ['label' => __('Late'), 'icon' => 'clock', 'tone' => 'text-amber-700 dark:text-amber-400'],
        'leave' => ['label' => __('On leave'), 'icon' => 'sun', 'tone' => 'text-sky-700 dark:text-sky-400'],
        'out' => ['label' => $isToday ? __('Not in yet') : __('Not in'), 'icon' => 'minus-circle', 'tone' => 'text-zinc-500'],
    ];
@endphp
<div class="flex max-w-5xl flex-col gap-6" data-test="staff-today">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ $isToday ? __('Staff today') : __('Staff on :day', ['day' => $date->format('D j M')]) }}</flux:heading>
            <flux:text>{{ __('Who has signed in, who is late (after :time), and who is on leave.', ['time' => $lateAfter]) }}</flux:text>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <flux:input type="date" wire:model.live="day" :max="today()->toDateString()" :label="__('Day')" class="w-44" />
            @if ($this->canManage())
                <flux:button icon="plus" wire:click="startRecord">{{ __('Record a sign-in') }}</flux:button>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="counts">
        @foreach ($states as $key => $s)
            <button type="button" wire:click="$set('show', '{{ $show === $key ? '' : $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}"
                @class(['flex items-center gap-3 rounded-xl border bg-white p-4 text-left transition dark:bg-zinc-900 focus-visible:outline-2 focus-visible:outline-accent',
                    'border-zinc-900 ring-1 ring-zinc-900 dark:border-white dark:ring-white' => $show === $key,
                    'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700/80' => $show !== $key])>
                <flux:icon :name="$s['icon']" class="size-6 {{ $s['tone'] }}" />
                <span>
                    <span class="block text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $counts[$key] ?? 0 }}</span>
                    <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $s['label'] }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <div class="w-full sm:w-64"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search staff')" :aria-label="__('Search staff')" /></div>

    @php $rows = $this->filtered($board); @endphp
    @if ($rows === [])
        <flux:text>{{ $board === [] ? __('No staff yet.') : __('No one matches.') }}</flux:text>
    @else
        <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="board">
            @foreach ($rows as $b)
                @php $s = $states[$b['state']]; @endphp
                <li class="flex flex-wrap items-center gap-3 px-4 py-2.5" wire:key="b-{{ $b['staff']->id }}">
                    <flux:icon :name="$s['icon']" variant="mini" class="size-5 {{ $s['tone'] }}" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $b['staff']->full_name }}</p>
                        <p class="text-xs text-zinc-500">{{ $b['staff']->job_title ?? '' }}</p>
                    </div>
                    <p class="text-sm tabular-nums {{ $s['tone'] }}">
                        @if ($b['row'])
                            {{ $b['row']->signed_in_at->format('H:i') }}@if ($b['row']->signed_out_at) – {{ $b['row']->signed_out_at->format('H:i') }}@endif
                            @if ($b['row']->recorded_by)<span class="text-xs text-zinc-500" title="{{ $b['row']->note }}"> · {{ __('recorded by HR') }}</span>@endif
                        @elseif ($b['state'] === 'leave')
                            {{ $b['leave'] }}
                        @else
                            {{ $s['label'] }}
                        @endif
                    </p>
                    @if ($this->canManage() && $b['state'] === 'out')
                        <flux:button size="sm" variant="ghost" wire:click="startRecord({{ $b['staff']->id }})">{{ __('Record') }}</flux:button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($this->canManage())
        <form wire:submit="saveLateAfter" class="flex flex-wrap items-end gap-2 border-t border-zinc-200 pt-5 dark:border-zinc-700">
            <div class="w-32"><flux:input type="time" wire:model="lateAfter" :label="__('Late after')" /></div>
            <flux:button type="submit" size="sm">{{ __('Save') }}</flux:button>
            <flux:error name="late_after" class="w-full" />
        </form>

        <flux:modal name="record-sign-in" class="md:w-[28rem]">
            <form wire:submit="saveRecord" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('Record a sign-in for :day', ['day' => $date->format('D j M')]) }}</flux:heading>
                <div>
                    <flux:select wire:model="record.staff_id" :label="__('Staff')" :placeholder="__('Choose…')">
                        @foreach ($this->staffList() as $st)<flux:select.option :value="$st->id">{{ $st->full_name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="staff" />
                </div>
                <div><flux:input type="time" wire:model="record.time" :label="__('Arrived at')" /><flux:error name="time" /><flux:error name="date" /></div>
                <div><flux:input wire:model="record.note" :label="__('Why')" maxlength="200" :placeholder="__('e.g. Signed the book at the gate')" /><flux:error name="note" /></div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Record') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
