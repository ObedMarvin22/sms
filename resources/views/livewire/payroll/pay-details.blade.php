@php
    use App\Support\Analytics\Figure;
    $money = fn (?int $p) => $p === null ? '—' : Figure::format($p, 'money');
    $rows = $this->rows();
    $person = $this->person();
@endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="pay-details">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Pay details') }}</flux:heading>
            <flux:text>{{ __(':month: what each person earns and has taken off. Take-home is an estimate until the month\'s payroll is worked out.', ['month' => $this->month()->format('F Y')]) }}</flux:text>
        </div>
        <div class="w-full sm:w-64"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search staff')" :aria-label="__('Search staff')" /></div>
    </div>

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Staff') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Basic') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Allowances') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Taken off') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Take-home (est.)') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($rows as $r)
                @php $p = $r['pay']; $e = $p['estimate']; @endphp
                <flux:table.row :key="'s'.$r['staff']->id">
                    <flux:table.cell>
                        <span class="font-medium">{{ $r['staff']->full_name }}</span>
                        <span class="block text-xs text-zinc-500">{{ $r['staff']->kind->label() }}@if (! $r['staff']->kind->paysSsnit()) · {{ __('no SSNIT') }}@endif</span>
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">
                        @if ($p['basic'] > 0){{ $money($p['basic']) }}@else<flux:badge size="sm" color="amber">{{ __('Not set') }}</flux:badge>@endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $money((int) collect($p['allowances'])->sum('amount')) }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $e ? $money($e['ssnit'] + $e['paye'] + $e['deductions']) : '—' }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums font-medium">{{ $e ? $money($e['net']) : '—' }}</flux:table.cell>
                    <flux:table.cell align="end"><flux:button size="sm" variant="ghost" wire:click="open({{ $r['staff']->id }})">{{ $this->canManage() ? __('Change') : __('View') }}</flux:button></flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="6">{{ __('No staff match.') }}</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="pay-person" class="md:w-[44rem]">
        @if ($person)
            @php
                $now = \App\Actions\Payroll\PayDetails::for($person, $this->month());
                $history = $this->history();
                $e = $now['estimate'];
            @endphp
            <div class="flex flex-col gap-5">
                <div>
                    <flux:heading size="lg">{{ $person->full_name }}</flux:heading>
                    <flux:text size="sm">{{ $person->kind->label() }} · {{ $person->kind->paysSsnit() ? __('pays SSNIT') : __('no SSNIT') }}@if ($e) · {{ __('take-home about :net a month', ['net' => $money($e['net'])]) }}@endif</flux:text>
                </div>

                @if ($e)
                    <dl class="grid grid-cols-2 gap-3 rounded-lg bg-zinc-50 p-3 text-sm sm:grid-cols-5 dark:bg-zinc-800/60">
                        @foreach ([__('Gross') => $e['gross'], __('SSNIT') => $e['ssnit'], __('PAYE') => $e['paye'], __('Other deductions') => $e['deductions'], __('Take-home') => $e['net']] as $label => $value)
                            <div><dt class="text-xs text-zinc-500">{{ $label }}</dt><dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $money($value) }}</dd></div>
                        @endforeach
                    </dl>
                @endif

                <section>
                    <flux:heading>{{ __('Pay and deductions') }}</flux:heading>
                    <ul class="mt-2 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                        @forelse ($history['items'] as $i)
                            @php $ended = $i->ends_on !== null && $i->ends_on->lt($this->month()); @endphp
                            <li class="flex flex-wrap items-center gap-3 py-2" wire:key="pi-{{ $i->id }}">
                                <span @class(['flex-1', 'text-zinc-400 line-through' => $ended])>
                                    {{ $i->label }}
                                    <span class="text-xs text-zinc-500">
                                        · {{ $i->kind === 'deduction' ? __('deduction') : ($i->kind === 'allowance' ? ($i->taxable ? __('taxable allowance') : __('allowance, not taxed')) : __('basic')) }}
                                        · {{ __('from :m', ['m' => $i->starts_on->format('M Y')]) }}@if ($i->ends_on) {{ __('to :m', ['m' => $i->ends_on->format('M Y')]) }}@endif
                                    </span>
                                </span>
                                <span class="tabular-nums {{ $i->kind === 'deduction' ? 'text-red-700 dark:text-red-400' : 'text-zinc-900 dark:text-zinc-100' }}">{{ $i->kind === 'deduction' ? '−' : '' }}{{ $money($i->amount) }}</span>
                                @if ($this->canManage() && $i->kind !== 'basic' && $i->ends_on === null)
                                    <flux:button size="xs" variant="ghost" wire:click="endItem({{ $i->id }})" wire:confirm="{{ __('End :label after last month?', ['label' => $i->label]) }}">{{ __('End') }}</flux:button>
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-zinc-500">{{ __('Nothing set yet. Start with the basic salary.') }}</li>
                        @endforelse
                    </ul>
                </section>

                @if ($history['loans']->isNotEmpty())
                    <section>
                        <flux:heading>{{ __('Loans and advances') }}</flux:heading>
                        <ul class="mt-2 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                            @foreach ($history['loans'] as $l)
                                @php $repaid = \App\Actions\Payroll\PayrollLedger::repaid($l); @endphp
                                <li class="flex flex-wrap items-center gap-3 py-2" wire:key="l-{{ $l->id }}">
                                    <span class="flex-1">{{ $l->label }} <span class="text-xs text-zinc-500">· {{ __(':m a month from :from', ['m' => $money($l->monthly), 'from' => $l->starts_on->format('M Y')]) }}</span></span>
                                    <span class="tabular-nums text-zinc-700 dark:text-zinc-300">{{ __(':repaid of :total repaid', ['repaid' => $money($repaid), 'total' => $money($l->principal)]) }}</span>
                                    @if ($l->stopped_at)
                                        <flux:badge size="sm">{{ __('Stopped') }}</flux:badge>
                                    @elseif ($repaid >= $l->principal)
                                        <flux:badge size="sm" color="green">{{ __('Repaid') }}</flux:badge>
                                    @elseif ($this->canManage())
                                        <flux:button size="xs" variant="ghost" wire:click="stopLoan({{ $l->id }})" wire:confirm="{{ __('Stop repayments of :label?', ['label' => $l->label]) }}">{{ __('Stop') }}</flux:button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($this->canManage())
                    <div class="grid gap-4 border-t border-zinc-200 pt-4 md:grid-cols-3 dark:border-zinc-700">
                        <form wire:submit="saveBasic" class="flex flex-col gap-2">
                            <flux:heading size="sm">{{ __('Basic salary') }}</flux:heading>
                            <flux:input wire:model="basic.amount" :label="__('A month, GH₵')" inputmode="decimal" />
                            <flux:error name="amount" />
                            <flux:input type="month" wire:model="basic.from" :label="__('From')" />
                            <flux:error name="starts_on" />
                            <flux:button type="submit" size="sm" variant="primary">{{ __('Save basic') }}</flux:button>
                        </form>
                        <form wire:submit="addItem" class="flex flex-col gap-2">
                            <flux:heading size="sm">{{ __('Allowance or deduction') }}</flux:heading>
                            <flux:select wire:model.live="item.kind" :aria-label="__('Kind')">
                                <flux:select.option value="allowance">{{ __('Allowance') }}</flux:select.option>
                                <flux:select.option value="deduction">{{ __('Deduction') }}</flux:select.option>
                            </flux:select>
                            <flux:input wire:model="item.label" :placeholder="$item['kind'] === 'allowance' ? __('e.g. Transport allowance') : __('e.g. Welfare dues')" :aria-label="__('Name')" />
                            <flux:error name="label" />
                            <flux:input wire:model="item.amount" :placeholder="__('A month, GH₵')" inputmode="decimal" :aria-label="__('Amount')" />
                            @if ($item['kind'] === 'allowance')<flux:checkbox wire:model="item.taxable" :label="__('Taxable')" />@endif
                            <flux:input type="month" wire:model="item.from" :aria-label="__('From')" />
                            <flux:button type="submit" size="sm">{{ __('Add') }}</flux:button>
                        </form>
                        <form wire:submit="addLoan" class="flex flex-col gap-2">
                            <flux:heading size="sm">{{ __('Loan or advance') }}</flux:heading>
                            <flux:input wire:model="loan.label" :aria-label="__('Name')" />
                            <flux:error name="loan_label" />
                            <flux:input wire:model="loan.principal" :placeholder="__('Total, GH₵')" inputmode="decimal" :aria-label="__('Total')" />
                            <flux:error name="principal" />
                            <flux:input wire:model="loan.monthly" :placeholder="__('Repaid a month, GH₵')" inputmode="decimal" :aria-label="__('A month')" />
                            <flux:error name="monthly" />
                            <flux:input type="month" wire:model="loan.from" :aria-label="__('First repayment')" />
                            <flux:error name="loan_starts_on" />
                            <flux:button type="submit" size="sm">{{ __('Add loan') }}</flux:button>
                        </form>
                    </div>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
