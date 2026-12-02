@php
    use App\Enums\PayrollStatus;
    use App\Support\Analytics\Figure;
    $money = fn (int $p) => Figure::format($p, 'money');
    $draft = $run->status === PayrollStatus::Draft;
    $slips = $this->payslips();
    $names = $this->staffList()->keyBy('id');
@endphp
<div class="flex max-w-6xl flex-col gap-6" data-test="payroll-run">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:link :href="route('payroll.runs')" wire:navigate class="text-sm">{{ __('Monthly payroll') }}</flux:link>
            <flux:heading size="xl" class="mt-1">{{ __('Payroll for :month', ['month' => $run->name()]) }}</flux:heading>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <flux:badge size="sm" :color="['draft' => 'zinc', 'submitted' => 'amber', 'approved' => 'sky', 'paid' => 'green'][$run->status->value]">{{ $run->status->label() }}</flux:badge>
                <flux:text size="sm">{{ __('Rates from :date', ['date' => $run->rates?->effective_from->format('j M Y')]) }}@if ($run->status->locked()) · {{ __('locked: corrections go into a later month') }}@endif</flux:text>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" variant="ghost" icon="document-arrow-down" :href="route('payroll.payslips', $run->id)">{{ __('All payslips (PDF)') }}</flux:button>
            @if ($draft && $this->canManage())
                <flux:button size="sm" variant="ghost" icon="arrow-path" wire:click="recompute">{{ __('Work out again') }}</flux:button>
                <flux:button size="sm" variant="ghost" icon="plus" wire:click="startOneOff">{{ __('One-off line') }}</flux:button>
                <flux:button size="sm" variant="ghost" icon="trash" wire:click="discard" wire:confirm="{{ __('Discard this draft? Nothing is kept.') }}">{{ __('Discard') }}</flux:button>
                <flux:button size="sm" variant="primary" icon="paper-airplane" wire:click="submit" wire:confirm="{{ __('Submit :month for approval?', ['month' => $run->name()]) }}">{{ __('Submit for approval') }}</flux:button>
            @elseif ($this->canApprove())
                <flux:modal.trigger name="send-back"><flux:button size="sm" variant="ghost">{{ __('Send back') }}</flux:button></flux:modal.trigger>
                <flux:button size="sm" variant="primary" icon="check" wire:click="approve" wire:confirm="{{ __('Approve :month? It cannot be changed afterwards.', ['month' => $run->name()]) }}">{{ __('Approve') }}</flux:button>
            @elseif ($run->status === PayrollStatus::Approved && $this->canManage())
                <flux:modal.trigger name="mark-paid"><flux:button size="sm" variant="primary" icon="banknotes">{{ __('Mark paid') }}</flux:button></flux:modal.trigger>
            @endif
        </div>
    </div>

    <flux:error name="run" />
    @if ($missing !== [])
        <flux:callout variant="warning" icon="exclamation-triangle"><flux:callout.text>{{ __('Left out: :who.', ['who' => implode('; ', $missing)]) }}</flux:callout.text></flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" data-test="totals">
        <x-analytics.kpi icon="users" :label="__('People')" :value="Figure::format($totals['people'])" />
        <x-analytics.kpi icon="banknotes" :label="__('Gross pay')" :value="$money($totals['gross'])" />
        <x-analytics.kpi icon="building-library" :label="__('SSNIT')" :value="$money($totals['ssnit_employee'] + $totals['ssnit_employer'])" :sub="__(':e staff, :r school', ['e' => $money($totals['ssnit_employee']), 'r' => $money($totals['ssnit_employer'])])" />
        <x-analytics.kpi icon="receipt-percent" :label="__('PAYE')" :value="$money($totals['paye'])" />
        <x-analytics.kpi icon="wallet" :label="__('Take-home')" :value="$money($totals['net'])" :sub="__('Cost to the school :c', ['c' => $money($totals['cost'])])" />
    </div>

    @if ($run->status->locked())
        @php $deadlines = $run->deadlines(); @endphp
        <section class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-4 md:grid-cols-[1fr_auto] dark:border-zinc-700/80 dark:bg-zinc-900" data-test="files">
            <div>
                <flux:heading>{{ __('Pay, then pay over SSNIT and PAYE') }}</flux:heading>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach (\App\Actions\Payroll\PayrollFiles::FILES as $key => $label)
                        <flux:button size="sm" icon="table-cells" :href="route('payroll.file', ['run' => $run->id, 'file' => $key])">{{ __($label) }}</flux:button>
                    @endforeach
                </div>
                <flux:text size="sm" class="mt-2">{{ __('Excel files with every column the bank, SSNIT and GRA need. Payment lists hold full account numbers: keep them safe.') }}</flux:text>
            </div>
            <div class="flex flex-col gap-2 text-sm md:min-w-72">
                @foreach (['ssnit' => __('SSNIT'), 'paye' => __('PAYE')] as $key => $label)
                    @php $paid = $run->getAttribute($key.'_paid_on'); $late = ! $paid && $deadlines[$key]->lt(today()); @endphp
                    <div class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 px-3 py-2 dark:border-zinc-700">
                        <span>
                            <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $label }}</span>
                            <span @class(['block text-xs', 'text-red-700 dark:text-red-400' => $late, 'text-zinc-500' => ! $late])>
                                {{ $paid ? __('Paid over :date', ['date' => $paid->format('j M Y')]) : __('Due by :date', ['date' => $deadlines[$key]->format('D j M')]) }}
                            </span>
                        </span>
                        @if (! $paid && $this->canManage())
                            <flux:button size="xs" wire:click="markFiled('{{ $key }}')" wire:confirm="{{ __('Mark :what paid over today?', ['what' => $label]) }}">{{ __('Mark paid') }}</flux:button>
                        @endif
                    </div>
                @endforeach
                <flux:error name="filed" />
            </div>
        </section>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-full sm:w-64"><flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search staff')" :aria-label="__('Search staff')" /></div>
    </div>

    <flux:table data-test="payslips">
        <flux:table.columns>
            <flux:table.column>{{ __('Staff') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Gross') }}</flux:table.column>
            <flux:table.column align="end">{{ __('SSNIT') }}</flux:table.column>
            <flux:table.column align="end">{{ __('PAYE') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Other deductions') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Take-home') }}</flux:table.column>
            @if ($run->status->locked() && $this->canManage())<flux:table.column></flux:table.column>@endif
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($slips as $p)
                <flux:table.row :key="'p'.$p->id">
                    <flux:table.cell>
                        <a href="{{ route('payroll.payslip', $p->id) }}" class="font-medium hover:underline">{{ $p->snapshot['name'] }}</a>
                        <span class="block text-xs text-zinc-500">
                            {{ $p->lines->where('kind', 'pay')->pluck('label')->join(', ') }}@if ($p->days_paid < $p->days_in_month) · <span class="text-amber-700 dark:text-amber-400">{{ __(':d of :n days', ['d' => $p->days_paid, 'n' => $p->days_in_month]) }}</span>@endif
                        </span>
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $money($p->gross) }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $money($p->ssnit_employee) }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $money($p->paye) }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $money($p->deductions) }}</flux:table.cell>
                    <flux:table.cell align="end" @class(['tabular-nums font-medium', 'text-red-700' => $p->net < 0])>{{ $money($p->net) }}</flux:table.cell>
                    @if ($run->status->locked() && $this->canManage())
                        <flux:table.cell align="end"><flux:button size="xs" variant="ghost" wire:click="startCorrection({{ $p->id }})">{{ __('Correct') }}</flux:button></flux:table.cell>
                    @endif
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="6">{{ __('No payslips. Set basic salaries in Pay details, then work it out again.') }}</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @php $oneOffs = $this->oneOffs(); @endphp
    @if ($oneOffs->isNotEmpty())
        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="one-offs">
            <flux:heading>{{ __('One-off lines this month') }}</flux:heading>
            <ul class="mt-2 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                @foreach ($oneOffs as $a)
                    <li class="flex flex-wrap items-center gap-3 py-2">
                        <span class="flex-1">{{ $names->get($a->staff_id)?->full_name }} · {{ $a->label }}@if ($a->reason)<span class="text-xs text-zinc-500"> · {{ $a->reason }}</span>@endif</span>
                        <span class="tabular-nums {{ $a->kind === 'deduction' ? 'text-red-700 dark:text-red-400' : '' }}">{{ $a->kind === 'deduction' ? '−' : '' }}{{ $money($a->amount) }}</span>
                        @if ($draft && $this->canManage() && $a->corrects_payslip_id === null)
                            <flux:button size="xs" variant="ghost" wire:click="removeOneOff({{ $a->id }})">{{ __('Remove') }}</flux:button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($draft && $this->canManage())
        <flux:modal name="one-off" class="md:w-[28rem]">
            <form wire:submit="addOneOff" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('One-off line for :month', ['month' => $run->name()]) }}</flux:heading>
                <div>
                    <flux:select wire:model="oneOff.staff_id" :label="__('Staff')" :placeholder="__('Choose…')">
                        @foreach ($this->staffList() as $s)<flux:select.option :value="$s->id">{{ $s->full_name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="staff" />
                </div>
                <flux:select wire:model.live="oneOff.kind" :label="__('Kind')">
                    <flux:select.option value="pay">{{ __('Pay (bonus, overtime…)') }}</flux:select.option>
                    <flux:select.option value="deduction">{{ __('Deduction') }}</flux:select.option>
                </flux:select>
                <div><flux:input wire:model="oneOff.label" :label="__('Name')" :placeholder="__('e.g. Overtime: extra classes')" /><flux:error name="label" /></div>
                <div><flux:input wire:model="oneOff.amount" :label="__('Amount, GH₵')" inputmode="decimal" /><flux:error name="amount" /></div>
                @if ($oneOff['kind'] === 'pay')
                    <flux:checkbox wire:model="oneOff.taxable" :label="__('Taxable (bonus and overtime are taxed as ordinary pay for now)')" />
                @endif
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Add') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($run->status->locked() && $this->canManage())
        <flux:modal name="correct" class="md:w-[30rem]">
            <form wire:submit="saveCorrection" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('Correct a payslip') }}</flux:heading>
                <flux:text size="sm">{{ __(':month is approved and stays as it is. The correction goes into :next.', ['month' => $run->name(), 'next' => \App\Actions\Payroll\CorrectPayslip::nextOpenMonth()->format('F Y')]) }}</flux:text>
                <flux:select wire:model.live="correction.kind" :label="__('What happened')">
                    <flux:select.option value="pay">{{ __('Underpaid: pay what is still owed') }}</flux:select.option>
                    <flux:select.option value="deduction">{{ __('Overpaid: take it back') }}</flux:select.option>
                </flux:select>
                <div><flux:input wire:model="correction.label" :label="__('What it is')" :placeholder="__('e.g. Responsibility allowance')" /><flux:error name="label" /></div>
                <div><flux:input wire:model="correction.amount" :label="__('Amount, GH₵')" inputmode="decimal" /><flux:error name="amount" /></div>
                @if ($correction['kind'] === 'pay')<flux:checkbox wire:model="correction.taxable" :label="__('Taxable pay')" />@endif
                <div><flux:input wire:model="correction.reason" :label="__('Reason (on the payslip)')" maxlength="200" :placeholder="__('e.g. Allowance missed in October')" /><flux:error name="reason" /></div>
                <flux:error name="correction" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Add correction') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    <flux:modal name="send-back" class="md:w-[28rem]">
        <form wire:submit="sendBack" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Send back to be changed') }}</flux:heading>
            <div><flux:textarea wire:model="reason" :label="__('What needs changing')" rows="2" maxlength="300" /><flux:error name="reason" /></div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Send back') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="mark-paid" class="md:w-[24rem]">
        <form wire:submit="markPaid" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Mark :month paid', ['month' => $run->name()]) }}</flux:heading>
            <flux:text size="sm">{{ __('Once the school has paid everyone from its own account.') }}</flux:text>
            <div><flux:input type="date" wire:model="paidOn" :label="__('Paid on')" :max="today()->toDateString()" /><flux:error name="paid_on" /></div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Mark paid') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
