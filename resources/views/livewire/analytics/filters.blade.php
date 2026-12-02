{{-- Filters in one row above the charts, and when the figures were worked out (Sprint 13). --}}
<div class="flex flex-wrap items-end gap-3" data-test="analytics-filters">
    <flux:select wire:model.live="termId" :label="__('Term')" class="w-56">
        <flux:select.option value="">{{ __('This term') }}</flux:select.option>
        @foreach ($this->terms() as $t)
            <flux:select.option :value="$t->id">{{ $t->name }}, {{ $t->academicYear->name }}</flux:select.option>
        @endforeach
    </flux:select>
    @if ($withClass ?? true)
        <flux:select wire:model.live="classId" :label="__('Class')" class="w-48">
            <flux:select.option value="">{{ __('Whole school') }}</flux:select.option>
            @foreach ($this->classes() as $c)
                <flux:select.option :value="$c->id">{{ $c->name }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif
    <div class="ms-auto flex flex-wrap items-center justify-end gap-x-3 gap-y-2 pb-1">
    @if (! empty($export))
        @php $query = array_filter(['term' => $termId ?: null, 'class' => $classId ?: null]); @endphp
        <flux:dropdown position="bottom" align="end">
            <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down">{{ __('Download') }}</flux:button>
            <flux:menu>
                <flux:menu.item icon="table-cells" :href="route('analytics.export', ['page' => $export, ...$query])">{{ __('Excel workbook') }}</flux:menu.item>
                <flux:menu.item icon="document-text" :href="route('analytics.export', ['page' => $export, 'format' => 'pdf', ...$query])">{{ __('PDF') }}</flux:menu.item>
            </flux:menu>
        </flux:dropdown>
    @endif
    @if (! empty($glance))
        <flux:button size="sm" icon="document-arrow-down" :href="route('analytics.glance', array_filter(['term' => $termId ?: null]))">{{ __('Term at a glance (PDF)') }}</flux:button>
    @endif
    <div class="flex items-center gap-2 text-xs text-zinc-500" wire:loading.class="opacity-50">
        @if ($figuresAt)
            <span>{{ __('Updated :time', ['time' => \Carbon\CarbonImmutable::parse($figuresAt)->format('H:i')]) }}</span>
            <span aria-hidden="true">·</span>
        @endif
        <button type="button" wire:click="refreshFigures" class="inline-flex items-center gap-1 font-medium text-zinc-700 hover:underline dark:text-zinc-300">
            <flux:icon.arrow-path variant="micro" wire:loading.class="animate-spin" wire:target="refreshFigures" />{{ __('Refresh') }}
        </button>
    </div>
    </div>
</div>
