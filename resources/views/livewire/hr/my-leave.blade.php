@php $balances = $this->balances(); $days = $this->days(); @endphp
<div class="flex max-w-4xl flex-col gap-6" data-test="my-leave">
    <div>
        <flux:heading size="xl">{{ __('My leave') }}</flux:heading>
        <flux:text>{{ __('What you have left this academic year, and your requests. Weekends, public holidays and school closures are not counted.') }}</flux:text>
    </div>

    @if ($balances === [])
        <flux:callout icon="information-circle"><flux:callout.text>{{ __('The school has not set up leave yet. Speak to the school office.') }}</flux:callout.text></flux:callout>
    @else
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-test="balances">
            @foreach ($balances as $b)
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900">
                    <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">{{ $b['type']->name }}</p>
                    @if ($b['left'] === null)
                        <p class="mt-1 text-sm text-zinc-500">{{ __('Ask when you need it') }}</p>
                    @else
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $b['left'] }} <span class="text-sm font-normal text-zinc-500">{{ __('days left') }}</span></p>
                        <p class="text-xs text-zinc-500">{{ __(':taken taken of :all', ['taken' => $b['taken'], 'all' => $b['days'] + $b['carried']]) }}@if ($b['pending']) · {{ __(':n waiting', ['n' => $b['pending']]) }}@endif</p>
                    @endif
                </div>
            @endforeach
        </div>

        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="ask">
            <flux:heading>{{ __('Ask for leave') }}</flux:heading>
            <form wire:submit="ask" class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <flux:select wire:model.live="typeId" :label="__('Kind of leave')" :placeholder="__('Choose…')">
                        @foreach ($balances as $b)<flux:select.option :value="$b['type']->id">{{ $b['type']->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="leave_type_id" />
                </div>
                <div><flux:input type="date" wire:model.live="from" :label="__('First day')" /><flux:error name="starts_on" /></div>
                <div><flux:input type="date" wire:model.live="to" :label="__('Last day')" :min="$from" /><flux:error name="ends_on" /></div>
                <div class="sm:col-span-2"><flux:textarea wire:model="reason" :label="__('Reason (optional)')" rows="2" maxlength="300" /><flux:error name="reason" /></div>
                <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                    <flux:text size="sm" data-test="days">
                        @if ($days !== null){{ trans_choice(':count day of leave|:count days of leave', $days) }}@else{{ __('Choose the kind of leave and the dates.') }}@endif
                    </flux:text>
                    <flux:button type="submit" variant="primary">{{ __('Ask for leave') }}</flux:button>
                </div>
            </form>
        </section>
    @endif

    <section data-test="requests">
        <flux:heading class="mb-2">{{ __('My requests') }}</flux:heading>
        @if ($this->requests()->isEmpty())
            <flux:text>{{ __('No leave asked for yet.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700/80 dark:bg-zinc-900">
                @foreach ($this->requests() as $r)
                    <li class="flex flex-wrap items-center gap-3 px-4 py-3" wire:key="r-{{ $r->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $r->type->name }} · {{ $r->when() }}</p>
                            <p class="text-xs text-zinc-500">{{ trans_choice(':count day|:count days', $r->days) }}@if ($r->decision_note) · {{ $r->decision_note }}@endif</p>
                        </div>
                        @include('livewire.hr.partials.leave-status', ['status' => $r->status])
                        @if ($r->status === \App\Enums\LeaveStatus::Pending || ($r->status === \App\Enums\LeaveStatus::Approved && $r->starts_on->gt(today())))
                            <flux:button size="sm" variant="ghost" wire:click="cancel({{ $r->id }})" wire:confirm="{{ __('Cancel this leave?') }}">{{ __('Cancel') }}</flux:button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
