<div class="flex max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Collections') }}</flux:heading>
            <flux:text>{{ __('Money received, by method, day, class and the person who recorded it. Reversed payments are left out.') }}</flux:text>
        </div>
        @if ($this->report)
            <div class="flex gap-2">
                <flux:button size="sm" icon="table-cells" :href="route('reports.export', ['report' => 'collections', 'format' => 'xlsx', ...$this->exportQuery()])" data-test="export-xlsx">{{ __('Excel') }}</flux:button>
                <flux:button size="sm" icon="document-arrow-down" :href="route('reports.export', ['report' => 'collections', 'format' => 'pdf', ...$this->exportQuery()])" data-test="export-pdf">{{ __('PDF') }}</flux:button>
            </div>
        @endif
    </div>

    {{-- Filters --}}
    <div class="flex flex-wrap items-end gap-3">
        <div class="w-40"><flux:input type="date" wire:model.live="from" :label="__('From')" /></div>
        <div class="w-40"><flux:input type="date" wire:model.live="to" :label="__('To')" /></div>
        <div class="w-48">
            <flux:select wire:model.live="method" :label="__('Method')">
                <flux:select.option value="">{{ __('All methods') }}</flux:select.option>
                @foreach ($this->methods() as $m)
                    <flux:select.option :value="$m->value">{{ $m->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="w-48">
            <flux:select wire:model.live="class" :label="__('Class')">
                <flux:select.option value="">{{ __('All classes') }}</flux:select.option>
                @foreach ($this->classes as $c)
                    <flux:select.option :value="(string) $c->id">{{ $c->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex gap-1">
            @foreach (['today' => __('Today'), 'week' => __('This week'), 'month' => __('This month'), 'term' => __('This term')] as $key => $label)
                <flux:button size="sm" variant="ghost" wire:click="range('{{ $key }}')">{{ $label }}</flux:button>
            @endforeach
        </div>
    </div>
    <flux:error name="from" /><flux:error name="to" /><flux:error name="method" />

    @if ($r = $this->report)
        {{-- Totals --}}
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="total">
                <flux:text size="sm">{{ __('Received') }}</flux:text>
                <div class="text-2xl font-semibold tabular-nums">{{ $r['total']->format() }}</div>
                <flux:text size="sm">{{ trans_choice(':count payment|:count payments', $r['count']) }}</flux:text>
            </div>
            @foreach ($r['byMethod'] as $row)
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text size="sm">{{ $row['method']->label() }}</flux:text>
                    <div class="text-xl font-semibold tabular-nums">{{ $row['total']->format() }}</div>
                    <flux:text size="sm">{{ trans_choice(':count payment|:count payments', $row['count']) }}</flux:text>
                </div>
            @endforeach
        </div>
        @if ($r['applications']['count'] > 0)
            <flux:text size="sm" data-test="application-fees">
                {{ trans_choice(':count application fee collected (:amount), not counted above: it is not on any student\'s fee account.|:count application fees collected (:amount), not counted above: they are not on any student\'s fee account.', $r['applications']['count'], ['amount' => $r['applications']['total']->format()]) }}
            </flux:text>
        @endif
        @if ($r['charges']->isPositive() || $r['reversed']['count'] > 0)
            <flux:text size="sm">
                @if ($r['charges']->isPositive()){{ __('Paystack charges paid by parents: :amount (not school income).', ['amount' => $r['charges']->format()]) }} @endif
                @if ($r['reversed']['count'] > 0){{ trans_choice(':count payment reversed (:amount) is not counted.|:count payments reversed (:amount) are not counted.', $r['reversed']['count'], ['amount' => $r['reversed']['total']->format()]) }}@endif
            </flux:text>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Cash-up --}}
            <section>
                <flux:heading size="lg" class="mb-2">{{ __('Cash-up by recorder') }}</flux:heading>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Recorded by') }}</flux:table.column>
                        <flux:table.column>{{ __('Method') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Payments') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Amount') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($r['byRecorder'] as $row)
                            <flux:table.row data-test="cashup">
                                <flux:table.cell>{{ $row['recorder'] }}</flux:table.cell>
                                <flux:table.cell>{{ $row['method']->label() }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $row['count'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $row['total']->format() }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="4">{{ __('No payments in this period.') }}</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </section>

            {{-- By class --}}
            <section>
                <flux:heading size="lg" class="mb-2">{{ __('By class') }}</flux:heading>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('Class') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Payments') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Amount') }}</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @forelse ($r['byClass'] as $row)
                            <flux:table.row>
                                <flux:table.cell>{{ $row['class'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $row['count'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $row['total']->format() }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="3">{{ __('No payments in this period.') }}</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </section>
        </div>

        {{-- By day, as simple bars --}}
        @if ($r['byDay'] !== [])
            @php($max = max(array_map(fn ($d) => $d['total']->pesewas, $r['byDay'])))
            <section>
                <flux:heading size="lg" class="mb-2">{{ __('By day') }}</flux:heading>
                <div class="flex flex-col gap-1" data-test="by-day">
                    @foreach ($r['byDay'] as $day)
                        <div class="grid grid-cols-[7rem_minmax(0,1fr)_7rem] items-center gap-3 text-sm">
                            <span class="text-zinc-500">{{ $day['date']->format('D j M') }}</span>
                            <span class="h-2.5 rounded-full bg-zinc-100 dark:bg-zinc-800"><span class="block h-2.5 rounded-full bg-accent" style="width: {{ $max > 0 ? max(2, round($day['total']->pesewas / $max * 100)) : 0 }}%"></span></span>
                            <span class="text-end tabular-nums">{{ $day['total']->format() }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Every payment --}}
        <section>
            <flux:heading size="lg" class="mb-2">{{ __('Payments') }}</flux:heading>
            <flux:table :paginate="$this->payments">
                <flux:table.columns>
                    <flux:table.column>{{ __('Receipt') }}</flux:table.column>
                    <flux:table.column>{{ __('Date') }}</flux:table.column>
                    <flux:table.column>{{ __('Student') }}</flux:table.column>
                    <flux:table.column>{{ __('Method') }}</flux:table.column>
                    <flux:table.column>{{ __('Recorded by') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Amount') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->payments as $payment)
                        <flux:table.row :key="'p-'.$payment->id">
                            <flux:table.cell class="font-mono text-xs">{{ $payment->receipt_number }}</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap">{{ $payment->paid_on->format('j M Y') }}</flux:table.cell>
                            <flux:table.cell>{{ $payment->student->full_name }} <span class="text-zinc-500">{{ $payment->student->currentEnrolment?->stream->full_name }}</span></flux:table.cell>
                            <flux:table.cell>{{ $payment->method->label() }}</flux:table.cell>
                            <flux:table.cell>{{ $payment->recorder?->name ?? __('Paystack') }}</flux:table.cell>
                            <flux:table.cell align="end" class="tabular-nums">{{ $payment->amount->format() }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </section>
    @endif
</div>
