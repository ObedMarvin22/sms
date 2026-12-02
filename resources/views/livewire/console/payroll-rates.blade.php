@php
    $cedis = fn (?int $p) => $p === null ? __('the rest') : 'GH₵'.number_format($p / 100, 2);
    $pct = fn (int $bp) => rtrim(rtrim(number_format($bp / 100, 2), '0'), '.').'%';
@endphp
<div class="flex max-w-4xl flex-col gap-6" data-test="payroll-rates">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Payroll rates') }}</flux:heading>
            <flux:text>{{ __('Ghana\'s monthly PAYE bands and SSNIT rates, for every school. A month is paid with the rates in force then; when a budget changes them, add new rates from their first month.') }}</flux:text>
        </div>
        @if ($this->canManage())
            <flux:button wire:click="startCreate" variant="primary" icon="plus">{{ __('New rates') }}</flux:button>
        @endif
    </div>

    @foreach ($this->sets() as $r)
        @php $current = $r->effective_from->lte(today()) && ! $this->sets()->contains(fn ($o) => $o->effective_from->gt($r->effective_from) && $o->effective_from->lte(today())); @endphp
        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900" wire:key="r-{{ $r->id }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <flux:heading>{{ __('From :date', ['date' => $r->effective_from->format('j F Y')]) }}</flux:heading>
                    @if ($r->note)<flux:text size="sm">{{ $r->note }}</flux:text>@endif
                </div>
                <div class="flex items-center gap-2">
                    @if ($current)<flux:badge color="green" size="sm">{{ __('In force') }}</flux:badge>@elseif ($r->effective_from->gt(today()))<flux:badge color="sky" size="sm">{{ __('Coming') }}</flux:badge>@endif
                    @if ($this->canManage() && $r->effective_from->gt(today()))
                        <flux:button size="sm" variant="ghost" wire:click="startEdit({{ $r->id }})">{{ __('Edit') }}</flux:button>
                    @endif
                </div>
            </div>
            <div class="mt-4 grid gap-6 md:grid-cols-2">
                <table class="w-full text-sm">
                    <caption class="mb-1 text-left text-xs text-zinc-500">{{ __('PAYE, monthly chargeable income') }}</caption>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($r->paye_bands as $i => $b)
                            <tr>
                                <td class="py-1 text-zinc-700 dark:text-zinc-300">{{ $i === 0 ? __('First') : ($b[0] === null ? __('Above that') : __('Next')) }} {{ $b[0] === null ? '' : $cedis($b[0]) }}</td>
                                <td class="py-1 text-right tabular-nums font-medium text-zinc-900 dark:text-zinc-100">{{ $pct((int) $b[1]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-zinc-500">{{ __('SSNIT, employee') }}</dt><dd class="text-right tabular-nums text-zinc-900 dark:text-zinc-100">{{ $pct($r->ssnit_employee_bp) }}</dd>
                    <dt class="text-zinc-500">{{ __('SSNIT, employer') }}</dt><dd class="text-right tabular-nums text-zinc-900 dark:text-zinc-100">{{ $pct($r->ssnit_employer_bp) }}</dd>
                    <dt class="text-zinc-500">{{ __('To SSNIT (Tier 1)') }}</dt><dd class="text-right tabular-nums text-zinc-900 dark:text-zinc-100">{{ $pct($r->ssnit_tier1_bp) }}</dd>
                    <dt class="text-zinc-500">{{ __('To Tier 2') }}</dt><dd class="text-right tabular-nums text-zinc-900 dark:text-zinc-100">{{ $pct($r->ssnit_employee_bp + $r->ssnit_employer_bp - $r->ssnit_tier1_bp) }}</dd>
                    <dt class="text-zinc-500">{{ __('Insurable earnings') }}</dt><dd class="text-right tabular-nums text-zinc-900 dark:text-zinc-100">{{ $cedis($r->ssnit_min_pesewas) }} – {{ $cedis($r->ssnit_max_pesewas) }}</dd>
                </dl>
            </div>
        </section>
    @endforeach

    @if ($this->canManage())
        <flux:modal name="rates" class="md:w-[34rem]">
            <form wire:submit="save" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ $editingId ? __('Change coming rates') : __('New rates') }}</flux:heading>
                <div><flux:input type="date" wire:model="form.effective_from" :label="__('In force from (the first of a month)')" /><flux:error name="effective_from" /></div>
                <fieldset>
                    <legend class="mb-2 text-sm font-medium">{{ __('PAYE bands (monthly)') }}</legend>
                    <div class="flex flex-col gap-2">
                        @foreach ($form['bands'] ?? [] as $i => $b)
                            <div class="grid grid-cols-[1fr_7rem] gap-2" wire:key="band-{{ $i }}">
                                <flux:input wire:model="form.bands.{{ $i }}.width" :placeholder="$loop->last ? __('The rest') : __('Amount in GH₵')" :disabled="$loop->last" :aria-label="__('Band amount')" />
                                <flux:input wire:model="form.bands.{{ $i }}.rate" :placeholder="__('Rate %')" :aria-label="__('Band rate')" />
                            </div>
                        @endforeach
                    </div>
                    <flux:button size="sm" variant="ghost" icon="plus" class="mt-2" wire:click="addBand">{{ __('Add a band') }}</flux:button>
                    <flux:error name="bands" />
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div><flux:input wire:model="form.ssnit_employee" :label="__('Employee %')" /><flux:error name="ssnit_employee" /></div>
                    <div><flux:input wire:model="form.ssnit_employer" :label="__('Employer %')" /><flux:error name="ssnit_employer" /></div>
                    <div><flux:input wire:model="form.ssnit_tier1" :label="__('To SSNIT %')" /><flux:error name="ssnit_tier1" /></div>
                    <div><flux:input wire:model="form.ssnit_min" :label="__('Lowest insurable GH₵')" /><flux:error name="ssnit_min" /></div>
                    <div><flux:input wire:model="form.ssnit_max" :label="__('Highest insurable GH₵')" /><flux:error name="ssnit_max" /></div>
                </div>
                <div><flux:input wire:model="form.note" :label="__('Note (where these come from)')" maxlength="255" /></div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
