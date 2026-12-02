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
