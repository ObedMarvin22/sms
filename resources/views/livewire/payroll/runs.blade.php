@php use App\Support\Analytics\Figure; @endphp
<div class="flex max-w-5xl flex-col gap-6" data-test="payroll-runs">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ __('Monthly payroll') }}</flux:heading>
            <flux:text>{{ __('Work out the month, check it, submit it for approval, then mark it paid once the school has paid everyone.') }}</flux:text>
        </div>
        @if ($this->canManage())
            <form wire:submit="start" class="flex items-end gap-2">
                <flux:input type="month" wire:model="month" :label="__('Month')" :max="today()->format('Y-m')" />
                <flux:button type="submit" variant="primary" icon="play">{{ __('Start payroll') }}</flux:button>
            </form>
        @endif
    </div>
    <flux:error name="month" />

    @php
        $corrections = $this->corrections();
        $names = \App\Models\Staff::whereIn('id', $corrections->pluck('staff_id'))->get()->keyBy('id');
        $figures = app(\App\Actions\Payroll\PayrollFigures::class);
        $months = $figures->months();
        $departments = $figures->departments();
    @endphp
    @if ($corrections->isNotEmpty())
        <section class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-900/60 dark:bg-amber-950/20" data-test="corrections">
            <flux:heading>{{ __('Corrections waiting') }}</flux:heading>
            <flux:text size="sm">{{ __('They go into the month shown when it is worked out.') }}</flux:text>
            <ul class="mt-2 divide-y divide-amber-100 text-sm dark:divide-amber-900/40">
                @foreach ($corrections as $c)
                    <li class="flex flex-wrap items-center gap-3 py-2">
                        <span class="flex-1 text-zinc-800 dark:text-zinc-200">{{ $names->get($c->staff_id)?->full_name }} · {{ $c->label }} <span class="text-xs text-zinc-500">· {{ $c->reason }}</span></span>
                        <span class="text-xs text-zinc-500">{{ $c->month->format('F Y') }}</span>
                        <span class="tabular-nums {{ $c->kind === 'deduction' ? 'text-red-700 dark:text-red-400' : 'text-zinc-900 dark:text-zinc-100' }}">{{ $c->kind === 'deduction' ? '−' : '' }}{{ Figure::format($c->amount, 'money') }}</span>
                        @if ($this->canManage())<flux:button size="xs" variant="ghost" wire:click="withdraw({{ $c->id }})" wire:confirm="{{ __('Withdraw this correction?') }}">{{ __('Withdraw') }}</flux:button>@endif
                    </li>
                @endforeach
            </ul>
            <flux:error name="correction" />
        </section>
    @endif

    @if (count($months) > 1)
        <div class="grid gap-4 lg:grid-cols-2" data-test="payroll-charts">
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900">
                <flux:heading>{{ __('Cost to the school by month') }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __("Gross pay plus the school's 13% SSNIT, approved months.") }}</flux:text>
                <x-chart.line format="money" :caption="__('Payroll cost by month')" :labels="array_column($months, 'label')"
                    :series="[['name' => __('Cost to the school'), 'values' => array_column($months, 'cost')], ['name' => __('Take-home'), 'values' => array_column($months, 'net')]]" />
            </section>
            <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900">
                <flux:heading>{{ __('By department, :month', ['month' => $departments['month']]) }}</flux:heading>
                <flux:text size="sm" class="mb-4">{{ __('Cost to the school.') }}</flux:text>
                <x-chart.bars format="money" :name="__('Cost')" :caption="__('Payroll cost by department')"
                    :rows="array_map(fn ($d) => ['label' => $d['label'], 'value' => $d['cost'], 'note' => trans_choice(':count person|:count people', $d['people'])], $departments['rows'])" />
            </section>
        </div>
    @endif

    @if ($this->runs()->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.banknotes class="size-8 text-zinc-400" />
            <flux:heading>{{ __('No payroll yet') }}</flux:heading>
            <flux:text class="max-w-md">{{ __('Set each person\'s basic salary in Pay details, then start this month\'s payroll.') }}</flux:text>
            <flux:button size="sm" :href="route('payroll.pay')" wire:navigate>{{ __('Pay details') }}</flux:button>
        </div>
    @else
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Month') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column align="end">{{ __('People') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Take-home') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Cost to the school') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->runs() as $run)
                    @php $t = \App\Actions\Payroll\RunPayroll::totals($run); @endphp
                    <flux:table.row :key="'r'.$run->id">
                        <flux:table.cell><a href="{{ route('payroll.run', $run->id) }}" wire:navigate class="font-medium hover:underline">{{ $run->name() }}</a></flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="['draft' => 'zinc', 'submitted' => 'amber', 'approved' => 'sky', 'paid' => 'green'][$run->status->value]">{{ $run->status->label() }}</flux:badge>
                            @if ($run->paid_on)<span class="ms-1 text-xs text-zinc-500">{{ $run->paid_on->format('j M') }}</span>@endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $t['people'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($t['net'], 'money') }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ Figure::format($t['cost'], 'money') }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif
</div>
