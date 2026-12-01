<div class="flex max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Term billing') }}</flux:heading>
            <flux:text>{{ __('What was billed for a term, what has been paid of it, and the discounts and scholarships given.') }}</flux:text>
        </div>
        @if ($this->term)
            <div class="flex gap-2">
                <flux:button size="sm" icon="table-cells" :href="route('reports.export', ['report' => 'billing', 'format' => 'xlsx', 'term' => $termId])">{{ __('Excel') }}</flux:button>
                <flux:button size="sm" icon="document-arrow-down" :href="route('reports.export', ['report' => 'billing', 'format' => 'pdf', 'term' => $termId])">{{ __('PDF') }}</flux:button>
            </div>
        @endif
    </div>

    <div class="w-64">
        <flux:select wire:model.live="termId" :label="__('Term')">
            @foreach ($this->terms as $t)
                <flux:select.option :value="(string) $t->id">{{ $t->name }}, {{ $t->academicYear->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($r = $this->report)
        @php($t = $r['totals'])
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"><flux:text size="sm">{{ __('Net billed') }}</flux:text><div class="text-2xl font-semibold tabular-nums">{{ $t['net']->format() }}</div><flux:text size="sm">{{ trans_choice(':count student|:count students', $t['students']) }}</flux:text></div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"><flux:text size="sm">{{ __('Paid') }}</flux:text><div class="text-2xl font-semibold tabular-nums">{{ $t['paid']->format() }}</div></div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"><flux:text size="sm">{{ __('Still owed') }}</flux:text><div class="text-2xl font-semibold tabular-nums">{{ $t['owing']->format() }}</div></div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="rate"><flux:text size="sm">{{ __('Collected') }}</flux:text><div class="text-2xl font-semibold tabular-nums">{{ $t['rate'] === null ? '—' : number_format($t['rate'], 1).'%' }}</div><flux:text size="sm">{{ __('Discounts given: :amount', ['amount' => $t['reductions']->format()]) }}</flux:text></div>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Class') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Students') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Net billed') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Paid') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Owed') }}</flux:table.column>
                <flux:table.column>{{ __('Collected') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($r['classes'] as $row)
                    <flux:table.row data-test="class-row">
                        <flux:table.cell class="font-medium">{{ $row['class'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['students'] }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['net']->format() }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['paid']->format() }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums">{{ $row['owing']->format() }}</flux:table.cell>
                        <flux:table.cell class="w-48">
                            @if ($row['rate'] !== null)
                                <div class="flex items-center gap-2">
                                    <span class="h-2 flex-1 rounded-full bg-zinc-100 dark:bg-zinc-800"><span class="block h-2 rounded-full bg-accent" style="width: {{ min(100, $row['rate']) }}%"></span></span>
                                    <span class="w-12 text-end text-sm tabular-nums">{{ number_format($row['rate'], 1) }}%</span>
                                </div>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row><flux:table.cell colspan="6">{{ __('No bills for this term yet. Bill the term under Fees → Billing.') }}</flux:table.cell></flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>

        <div class="grid gap-6 lg:grid-cols-2">
            <section>
                <flux:heading size="lg" class="mb-2">{{ __('By fee item') }}</flux:heading>
                <flux:table>
                    <flux:table.rows>
                        @foreach ($r['items'] as $item)
                            <flux:table.row>
                                <flux:table.cell>{{ $item['name'] }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ trans_choice(':count student|:count students', $item['students']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $item['amount']->format() }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </section>
            <section>
                <flux:heading size="lg" class="mb-2">{{ __('Discounts and scholarships') }}</flux:heading>
                <flux:table>
                    <flux:table.rows>
                        @forelse ($r['reductions'] as $item)
                            <flux:table.row>
                                <flux:table.cell>{{ $item['name'] }} <span class="text-zinc-500">{{ $item['kind'] }}</span></flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ trans_choice(':count student|:count students', $item['students']) }}</flux:table.cell>
                                <flux:table.cell align="end" class="tabular-nums">{{ $item['amount']->format() }}</flux:table.cell>
                            </flux:table.row>
                        @empty
                            <flux:table.row><flux:table.cell colspan="3">{{ __('None given this term.') }}</flux:table.cell></flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </section>
        </div>
    @endif
</div>
