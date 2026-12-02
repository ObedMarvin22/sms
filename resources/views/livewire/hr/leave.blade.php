@php
    $waiting = $this->waiting();
    $tabs = ['waiting' => __('Waiting').($waiting->isNotEmpty() ? ' ('.$waiting->count().')' : ''), 'away' => __('Who is away'), 'all' => __('All leave')];
@endphp
<div class="flex max-w-5xl flex-col gap-6" data-test="leave">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Leave') }}</flux:heading>
            <flux:text>{{ __('Approve or decline staff leave, and see who is away.') }}</flux:text>
        </div>
        @if ($this->canManage())
            <flux:button icon="plus" wire:click="startRecord">{{ __('Record leave for someone') }}</flux:button>
        @endif
    </div>

    <div class="inline-flex w-fit gap-1 rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist">
        @foreach ($tabs as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                @class(['rounded-md px-3 py-1.5 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-accent',
                    'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' => $tab === $key,
                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $tab !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'waiting')
        @if ($waiting->isEmpty())
            <div class="flex items-center gap-2 rounded-xl border border-dashed border-zinc-300 p-6 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                <flux:icon.check-circle variant="mini" class="text-green-600" />{{ __('No leave waiting for a decision.') }}
            </div>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="waiting">
                @foreach ($waiting as $r)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" wire:key="w-{{ $r->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $r->staff->full_name }} · {{ $r->type->name }}</p>
                            <p class="text-xs text-zinc-500">{{ $r->when() }} · {{ trans_choice(':count day|:count days', $r->days) }}@if ($r->reason) · {{ $r->reason }}@endif</p>
                        </div>
                        @if ($this->canDecide())
                            <flux:button size="sm" variant="ghost" wire:click="startDecision({{ $r->id }}, false)">{{ __('Decline') }}</flux:button>
                            <flux:button size="sm" variant="primary" wire:click="startDecision({{ $r->id }}, true)">{{ __('Approve') }}</flux:button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    @elseif ($tab === 'away')
        @php $away = $this->away(); @endphp
        @if ($away === [])
            <flux:text>{{ __('No one is on approved leave in the next four weeks.') }}</flux:text>
        @else
            <div class="flex flex-col gap-2" data-test="away">
                @foreach ($away as $day => $people)
                    <div class="flex flex-wrap items-start gap-4 rounded-lg border border-zinc-200 bg-white px-4 py-2.5 dark:border-zinc-700/80 dark:bg-zinc-900">
                        <p class="w-24 shrink-0 text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ \Carbon\CarbonImmutable::parse($day)->format('D j M') }}</p>
                        <div class="flex flex-1 flex-wrap gap-2">
                            @foreach ($people as $r)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-zinc-100 px-2.5 py-0.5 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $r->staff->full_name }} <span class="text-xs text-zinc-500">{{ $r->type->name }}</span></span>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @else
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-full sm:w-64"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search staff')" :aria-label="__('Search staff')" /></div>
            <flux:select wire:model.live="status" class="w-48" :aria-label="__('Status')">
                <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
                @foreach (\App\Enums\LeaveStatus::cases() as $s)<flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>@endforeach
            </flux:select>
        </div>
        @php $all = $this->all(); @endphp
        <flux:table :paginate="$all">
            <flux:table.columns>
                <flux:table.column>{{ __('Staff') }}</flux:table.column>
                <flux:table.column>{{ __('Leave') }}</flux:table.column>
                <flux:table.column>{{ __('When') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Days') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($all as $r)
                    <flux:table.row :key="'a'.$r->id">
                        <flux:table.cell class="font-medium">{{ $r->staff->full_name }}</flux:table.cell>
                        <flux:table.cell>{{ $r->type->name }}</flux:table.cell>
                        <flux:table.cell>{{ $r->when() }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $r->days }}</flux:table.cell>
                        <flux:table.cell>
                            @include('livewire.hr.partials.leave-status', ['status' => $r->status])
                            @if ($r->decider)<span class="ms-1 text-xs text-zinc-500">{{ __('by :name', ['name' => $r->decider->name]) }}</span>@endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="5">{{ __('No leave matches.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="decide" class="md:w-[28rem]">
        <form wire:submit="decide" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $approving ? __('Approve leave') : __('Decline leave') }}</flux:heading>
            <div>
                <flux:textarea wire:model="note" :label="$approving ? __('Note (optional)') : __('Why (they will see this)')" rows="2" maxlength="300" />
                <flux:error name="note" /><flux:error name="status" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" :variant="$approving ? 'primary' : 'danger'">{{ $approving ? __('Approve') : __('Decline') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($this->canManage())
        <flux:modal name="record" class="md:w-[32rem]">
            <form wire:submit="saveRecord" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('Record leave for someone') }}</flux:heading>
                <flux:text size="sm">{{ __('For leave asked for on paper, or sick leave taken already. It still needs a decision.') }}</flux:text>
                <div>
                    <flux:select wire:model="record.staff_id" :label="__('Staff')" :placeholder="__('Choose…')">
                        @foreach ($this->staffList() as $s)<flux:select.option :value="$s->id">{{ $s->full_name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="staff" />
                </div>
                <div>
                    <flux:select wire:model="record.type_id" :label="__('Kind of leave')" :placeholder="__('Choose…')">
                        @foreach ($this->types() as $t)<flux:select.option :value="$t->id">{{ $t->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="leave_type_id" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><flux:input type="date" wire:model="record.from" :label="__('First day')" /><flux:error name="starts_on" /></div>
                    <div><flux:input type="date" wire:model="record.to" :label="__('Last day')" /><flux:error name="ends_on" /></div>
                </div>
                <div><flux:textarea wire:model="record.reason" :label="__('Reason (optional)')" rows="2" maxlength="300" /><flux:error name="reason" /></div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Record') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
