@php($r = $this->report)
<div class="flex max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Debtors') }}</flux:heading>
            <flux:text>{{ __('Who owes the school now, split into this term and earlier terms. Overdue: instalments already due, and anything from earlier terms.') }}</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button size="sm" icon="table-cells" :href="route('reports.export', ['report' => 'debtors', 'format' => 'xlsx', ...$this->exportQuery()])">{{ __('Excel') }}</flux:button>
            <flux:button size="sm" icon="document-arrow-down" :href="route('reports.export', ['report' => 'debtors', 'format' => 'pdf', ...$this->exportQuery()])">{{ __('PDF') }}</flux:button>
        </div>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div class="w-44">
            <flux:select wire:model.live="class" :label="__('Class')">
                <flux:select.option value="">{{ __('All classes') }}</flux:select.option>
                @foreach ($this->classes as $c)<flux:select.option :value="(string) $c->id">{{ $c->name }}</flux:select.option>@endforeach
            </flux:select>
        </div>
        <div class="w-40">
            <flux:select wire:model.live="level" :label="__('Level')">
                <flux:select.option value="">{{ __('All levels') }}</flux:select.option>
                @foreach ($this->levels() as $l)<flux:select.option :value="$l->value">{{ $l->label() }}</flux:select.option>@endforeach
            </flux:select>
        </div>
        <div class="w-36">
            <flux:select wire:model.live="residence" :label="__('Day or boarding')">
                <flux:select.option value="">{{ __('Both') }}</flux:select.option>
                @foreach ($this->residences() as $res)<flux:select.option :value="$res->value">{{ $res->label() }}</flux:select.option>@endforeach
            </flux:select>
        </div>
        <div class="w-36"><flux:input wire:model.live.debounce.500ms="min" :label="__('Owing at least')" placeholder="0.00" /></div>
        <flux:checkbox wire:model.live="overdueOnly" :label="__('Overdue only')" class="pb-2" />
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="owing">
            <flux:text size="sm">{{ trans_choice(':count student owes|:count students owe', $r['count']) }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums">{{ $r['owing']->format() }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text size="sm">{{ __('From earlier terms') }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums">{{ $r['earlier']->format() }}</div>
        </div>
        <div class="rounded-xl border border-red-200 bg-red-50/50 p-4 dark:border-red-900 dark:bg-red-950/20">
            <flux:text size="sm">{{ __('Overdue now') }}</flux:text>
            <div class="text-2xl font-semibold tabular-nums text-red-700 dark:text-red-400">{{ $r['overdue']->format() }}</div>
        </div>
    </div>

    @if ($this->canRemind() && $r['count'] > 0)
        <div class="flex flex-wrap items-center gap-2">
            <flux:button size="sm" variant="ghost" wire:click="selectAll">{{ __('Choose all :count', ['count' => $r['count']]) }}</flux:button>
            @if ($selected !== [])
                <flux:button size="sm" wire:click="$set('selected', [])" variant="ghost">{{ __('Clear') }}</flux:button>
                <flux:modal.trigger name="remind">
                    <flux:button size="sm" variant="primary" icon="chat-bubble-left-ellipsis" data-test="remind">{{ trans_choice('Remind :count family|Remind :count families', count($selected)) }}</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    @endif

    <flux:table>
        <flux:table.columns>
            @if ($this->canRemind())<flux:table.column></flux:table.column>@endif
            <flux:table.column>{{ __('Student') }}</flux:table.column>
            <flux:table.column>{{ __('Main contact') }}</flux:table.column>
            <flux:table.column align="end">{{ __('This term') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Earlier') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Overdue') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Owing') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($r['rows'] as $row)
                <flux:table.row :key="'d-'.$row['student']->id" data-test="debtor">
                    @if ($this->canRemind())
                        <flux:table.cell><flux:checkbox wire:model.live="selected" :value="(string) $row['student']->id" :aria-label="__('Choose :name', ['name' => $row['student']->full_name])" /></flux:table.cell>
                    @endif
                    <flux:table.cell>
                        <a href="{{ route('students.show', $row['student']) }}" class="font-medium hover:underline" wire:navigate>{{ $row['student']->full_name }}</a>
                        <flux:text size="sm">{{ $row['class'] }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $row['guardian'] ?? '—' }}
                        @if ($row['phone'])<flux:text size="sm" class="tabular-nums">{{ $row['phone'] }}</flux:text>@endif
                    </flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $row['this_term']->format() }}</flux:table.cell>
                    <flux:table.cell align="end" class="tabular-nums">{{ $row['earlier']->isPositive() ? $row['earlier']->format() : '—' }}</flux:table.cell>
                    <flux:table.cell align="end" @class(['tabular-nums', 'font-medium text-red-700 dark:text-red-400' => $row['overdue']->isPositive()])>{{ $row['overdue']->isPositive() ? $row['overdue']->format() : '—' }}</flux:table.cell>
                    <flux:table.cell align="end" class="font-medium tabular-nums">{{ $row['owing']->format() }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row><flux:table.cell colspan="7">{{ __('Nobody owes anything with these filters.') }}</flux:table.cell></flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    @if ($this->canRemind())
        <flux:modal name="remind" class="md:w-[28rem]">
            <div class="flex flex-col gap-4">
                <flux:heading size="lg">{{ trans_choice('Remind :count family|Remind :count families', count($selected)) }}</flux:heading>
                <flux:text>{{ __('Each family gets an in-app notice, and their main contact one SMS: ":school: [child]\'s school fees balance is [amount]. Please pay at the school office or in the parent app."', ['school' => app(\App\Support\Tenancy\CurrentSchool::class)->require()->name]) }}</flux:text>
                <flux:text>{{ __('This uses up to :count SMS credits. You have :credit.', ['count' => count($selected), 'credit' => number_format($this->credit())]) }}</flux:text>
                <flux:text size="sm">{{ __('Anyone reminded in the last 3 days is skipped.') }}</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" wire:click="remind">{{ __('Send reminders') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
