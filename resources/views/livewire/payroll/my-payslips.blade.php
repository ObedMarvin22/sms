@php $money = fn (int $p) => \App\Support\Analytics\Figure::format($p, 'money'); $slips = $this->payslips(); @endphp
<div class="flex max-w-3xl flex-col gap-6" data-test="my-payslips">
    <div>
        <flux:heading size="xl">{{ __('My payslips') }}</flux:heading>
        <flux:text>{{ __('Your pay, month by month, once each month\'s payroll is approved. Only you and the school\'s payroll staff can see these.') }}</flux:text>
    </div>
    @if ($slips->isEmpty())
        <div class="flex flex-col items-center gap-2 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center dark:border-zinc-700">
            <flux:icon.document-text class="size-8 text-zinc-400" />
            <flux:text>{{ __('No payslips yet. They appear here when the school approves a month\'s payroll.') }}</flux:text>
        </div>
    @else
        <ul class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-700 dark:border-zinc-700/80 dark:bg-zinc-900">
            @foreach ($slips as $p)
                <li class="flex flex-wrap items-center gap-4 px-4 py-3" wire:key="p-{{ $p->id }}">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ $p->run->name() }}</p>
                        <p class="text-xs text-zinc-500">{{ __('Gross :g · PAYE :t · SSNIT :s', ['g' => $money($p->gross), 't' => $money($p->paye), 's' => $money($p->ssnit_employee)]) }}</p>
                    </div>
                    <p class="text-right">
                        <span class="block text-xs text-zinc-500">{{ __('Take-home') }}</span>
                        <span class="font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $money($p->net) }}</span>
                    </p>
                    <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('payroll.payslip', $p->id)" :aria-label="__('Download :month payslip', ['month' => $p->run->name()])">{{ __('PDF') }}</flux:button>
                </li>
            @endforeach
        </ul>
    @endif
</div>
