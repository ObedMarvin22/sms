@php($colors = ['submitted' => 'sky', 'invited' => 'violet', 'offered' => 'green', 'waitlisted' => 'amber', 'declined' => 'zinc', 'accepted' => 'emerald', 'withdrawn' => 'zinc', 'admitted' => 'green'])
<div class="flex max-w-6xl flex-col gap-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Applications') }}</flux:heading>
            <flux:text>{{ __('Applications sent on the school\'s Apply page. Open one to see the documents and decide.') }}</flux:text>
        </div>
    </div>

    @php($summary = $this->summary)
    @if ($summary['rows'] !== [])
        <section class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="summary">
            <table class="w-full min-w-[40rem] text-sm">
                <thead class="bg-zinc-50 text-left text-zinc-500 dark:bg-zinc-800/60">
                    <tr>
                        <th class="px-3 py-2 font-medium">{{ __('Class') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Applied') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Invited') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Offered') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Accepted') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Admitted') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Places left') }}</th>
                        <th class="px-3 py-2 text-end font-medium">{{ __('Fees paid') }}</th>
                    </tr>
                </thead>
                <tbody class="tabular-nums">
                    @foreach ($summary['rows'] as $row)
                        <tr class="border-t border-zinc-100 dark:border-zinc-800" wire:key="sum-{{ $row['intake']->id }}">
                            <td class="px-3 py-2">{{ $row['intake']->schoolClass->name }}, {{ $row['intake']->entry_year }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['applied'] }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['invited'] }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['offered'] }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['accepted'] }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['admitted'] }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['left'] ?? '—' }}</td>
                            <td class="px-3 py-2 text-end">{{ $row['fees']->format() }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-zinc-200 font-medium tabular-nums dark:border-zinc-700">
                    <tr>
                        <td class="px-3 py-2">{{ __('All classes') }}</td>
                        <td class="px-3 py-2 text-end">{{ $summary['totals']['applied'] }}</td>
                        <td colspan="3"></td>
                        <td class="px-3 py-2 text-end">{{ $summary['totals']['admitted'] }}</td>
                        <td></td>
                        <td class="px-3 py-2 text-end">{{ $summary['totals']['fees']->format() }}</td>
                    </tr>
                </tfoot>
            </table>
        </section>
    @endif

    {{-- Counts per status: click one to filter. --}}
    <div class="flex flex-wrap gap-2" data-test="status-counts">
        <button type="button" wire:click="$set('status', '')" @class(['rounded-full border px-3 py-1 text-sm', 'border-accent bg-accent/10 font-medium' => $status === '', 'border-zinc-200 dark:border-zinc-700' => $status !== ''])>
            {{ __('All') }} <span class="tabular-nums text-zinc-500">{{ array_sum($this->counts) }}</span>
        </button>
        @foreach ($this->statuses() as $s)
            @if (($this->counts[$s->value] ?? 0) > 0)
                <button type="button" wire:click="$set('status', '{{ $s->value }}')" @class(['rounded-full border px-3 py-1 text-sm', 'border-accent bg-accent/10 font-medium' => $status === $s->value, 'border-zinc-200 dark:border-zinc-700' => $status !== $s->value])>
                    {{ $s->label() }} <span class="tabular-nums text-zinc-500">{{ $this->counts[$s->value] }}</span>
                </button>
            @endif
        @endforeach
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <flux:select wire:model.live="intakeId" :label="__('Class')" class="w-60">
            <flux:select.option value="">{{ __('Every class') }}</flux:select.option>
            @foreach ($this->intakes as $intake)
                <flux:select.option :value="$intake->id">{{ $intake->schoolClass->name }}, {{ $intake->entry_year }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live.debounce.300ms="search" :label="__('Search')" icon="magnifying-glass" :placeholder="__('Name, reference or phone')" class="w-72" />
    </div>

    <flux:table :paginate="$applications">
        <flux:table.columns>
            <flux:table.column>{{ __('Child') }}</flux:table.column>
            <flux:table.column>{{ __('Class') }}</flux:table.column>
            <flux:table.column>{{ __('Parent') }}</flux:table.column>
            <flux:table.column>{{ __('Fee') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Sent') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($applications as $application)
                <flux:table.row :key="'application-'.$application->id" data-test="application">
                    <flux:table.cell>
                        <flux:link :href="route('admissions.application', $application)" wire:navigate class="font-medium">{{ $application->child_name }}</flux:link>
                        <div class="font-mono text-xs text-zinc-500">{{ $application->reference }}</div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $application->intake->schoolClass->name }}</flux:table.cell>
                    <flux:table.cell>{{ $application->guardian_name }}<div class="text-xs text-zinc-500">{{ $application->phone }}</div></flux:table.cell>
                    <flux:table.cell>
                        @if ($application->fee->isZero())
                            <span class="text-zinc-500">—</span>
                        @elseif ($application->fee_paid_at)
                            <flux:badge size="sm" color="green">{{ __('Paid') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="amber">{{ __('Not paid') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell><flux:badge size="sm" :color="$colors[$application->status->value]">{{ $application->status->label() }}</flux:badge></flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap text-zinc-500">{{ $application->submitted_at->format('j M Y') }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">{{ $search !== '' || $status !== '' || $intakeId !== '' ? __('No application matches. Try another filter.') : __('No applications yet. They appear here as parents send them.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</div>
