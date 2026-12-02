@php
    $private = $this->canSeePrivate();
    $edit = $this->canEdit();
    $initials = mb_strtoupper(mb_substr($s->first_name, 0, 1).mb_substr($s->last_name, 0, 1));
    $row = fn (string $label, ?string $value) => ['label' => $label, 'value' => $value];
@endphp
<div class="flex max-w-5xl flex-col gap-6" data-test="staff-file">
    <div class="flex flex-wrap items-center gap-4">
        <span class="grid size-14 shrink-0 place-items-center rounded-full bg-zinc-100 text-lg font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200" aria-hidden="true">{{ $initials }}</span>
        <div class="min-w-0 flex-1">
            <flux:heading size="xl">{{ $s->full_name }}</flux:heading>
            <flux:text>{{ collect([$s->job_title, $s->department])->filter()->join(' · ') ?: __('No job title yet') }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:badge color="zinc">{{ $s->kind->label() }}</flux:badge>
            <flux:badge :color="$s->isActive() ? 'green' : 'zinc'">{{ $s->isActive() ? __('Working here') : __('Has left') }}</flux:badge>
        </div>
    </div>

    @if ($this->isSelf() && ! $edit)
        <flux:callout icon="information-circle" variant="secondary">
            <flux:callout.text>{{ __('This is what the school holds about you. To change anything, speak to the school office.') }}</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Employment --}}
        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900 lg:col-span-2" data-test="employment">
            <div class="mb-4 flex items-center justify-between gap-3">
                <flux:heading>{{ __('Employment') }}</flux:heading>
                @if ($edit)<flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit('employment')">{{ __('Edit') }}</flux:button>@endif
            </div>
            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    $row(__('Staff number'), $s->staff_number),
                    $row(__('Kind'), $s->kind->label()),
                    $row(__('Grade'), $s->grade),
                    $row(__('Department'), $s->department),
                    $row(__('Started'), $s->employed_on?->format('j M Y')),
                    $row(__('Probation ends'), $s->probation_ends_on?->format('j M Y')),
                    $row(__('Contract ends'), $s->contract_ends_on?->format('j M Y')),
                    $row(__('Phone'), $s->phone),
                ] as $item)
                    <div>
                        <dt class="text-xs text-zinc-500">{{ $item['label'] }}</dt>
                        <dd class="mt-0.5 text-sm text-zinc-900 dark:text-zinc-100">{{ $item['value'] ?? '—' }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="mt-5">
                <p class="text-xs text-zinc-500">{{ __('Qualifications') }}</p>
                @forelse ($s->qualifications ?? [] as $q)
                    <p class="mt-1 text-sm text-zinc-900 dark:text-zinc-100">{{ $q['name'] }}@if ($q['institution'])<span class="text-zinc-500">, {{ $q['institution'] }}</span>@endif @if ($q['year'])<span class="text-zinc-500"> ({{ $q['year'] }})</span>@endif</p>
                @empty
                    <p class="mt-1 text-sm text-zinc-500">{{ __('None recorded.') }}</p>
                @endforelse
            </div>
        </section>

        @if ($private)
            <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="personal">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <flux:heading class="flex items-center gap-2"><flux:icon.lock-closed variant="micro" class="text-zinc-400" />{{ __('Personal') }}</flux:heading>
                    @if ($edit)<flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit('personal')">{{ __('Edit') }}</flux:button>@endif
                </div>
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    @foreach ([
                        $row(__('Date of birth'), $s->date_of_birth ? \Carbon\CarbonImmutable::parse($s->date_of_birth)->format('j M Y') : null),
                        $row(__('Ghana Card'), $s->ghana_card),
                        $row(__('SSNIT number'), $s->ssnit_number),
                        $row(__('Address'), $s->address),
                        $row(__('Next of kin'), collect([$s->next_of_kin_name, $s->next_of_kin_relationship ? '('.$s->next_of_kin_relationship.')' : null])->filter()->join(' ') ?: null),
                        $row(__('Next of kin\'s phone'), $s->next_of_kin_phone),
                    ] as $item)
                        <div>
                            <dt class="text-xs text-zinc-500">{{ $item['label'] }}</dt>
                            <dd class="mt-0.5 text-sm break-words text-zinc-900 dark:text-zinc-100">{{ $item['value'] ?? '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="pay">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <flux:heading class="flex items-center gap-2"><flux:icon.lock-closed variant="micro" class="text-zinc-400" />{{ __('How they are paid') }}</flux:heading>
                    @if ($edit)<flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="edit('pay')">{{ __('Edit') }}</flux:button>@endif
                </div>
                <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    @foreach ([
                        $row(__('Method'), $s->pay_method?->label()),
                        $row(__('Bank'), collect([$s->bank_name, $s->bank_branch])->filter()->join(', ') ?: null),
                        $row(__('Account number'), $s->bank_account),
                        $row(__('Mobile money'), $s->momo_number),
                    ] as $item)
                        <div>
                            <dt class="text-xs text-zinc-500">{{ $item['label'] }}</dt>
                            <dd class="mt-0.5 text-sm tabular-nums text-zinc-900 dark:text-zinc-100">{{ $item['value'] ?? '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
            @php $pay = $this->pay(); @endphp
            @if ($pay !== null)
                <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900 lg:col-span-2" data-test="salary">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <flux:heading class="flex items-center gap-2"><flux:icon.lock-closed variant="micro" class="text-zinc-400" />{{ __('Pay this month') }}</flux:heading>
                        @can('view-payroll')<flux:link :href="route('payroll.pay', ['q' => $s->first_name])" wire:navigate class="text-sm">{{ __('Pay details') }}</flux:link>@endcan
                    </div>
                    @if ($pay['basic'] === 0)
                        <flux:text size="sm">{{ __('No basic salary set yet.') }}</flux:text>
                    @else
                        @php $money = fn (int $p) => \App\Support\Analytics\Figure::format($p, 'money'); $e = $pay['estimate']; @endphp
                        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
                            <div><dt class="text-xs text-zinc-500">{{ __('Basic') }}</dt><dd class="tabular-nums text-zinc-900 dark:text-zinc-100">{{ $money($pay['basic']) }}</dd></div>
                            <div><dt class="text-xs text-zinc-500">{{ __('Allowances') }}</dt><dd class="tabular-nums text-zinc-900 dark:text-zinc-100">{{ $money((int) collect($pay['allowances'])->sum('amount')) }}</dd></div>
                            @if ($e)
                                <div><dt class="text-xs text-zinc-500">{{ __('SSNIT and PAYE') }}</dt><dd class="tabular-nums text-zinc-900 dark:text-zinc-100">{{ $money($e['ssnit'] + $e['paye']) }}</dd></div>
                                <div><dt class="text-xs text-zinc-500">{{ __('Other deductions') }}</dt><dd class="tabular-nums text-zinc-900 dark:text-zinc-100">{{ $money($e['deductions']) }}</dd></div>
                                <div><dt class="text-xs text-zinc-500">{{ __('Take-home (est.)') }}</dt><dd class="font-medium tabular-nums text-zinc-900 dark:text-zinc-100">{{ $money($e['net']) }}</dd></div>
                            @endif
                        </dl>
                    @endif
                </section>
            @endif
            @php $balances = $this->balances(); @endphp
            <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900 lg:col-span-2" data-test="leave">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <flux:heading>{{ __('Leave this year') }}</flux:heading>
                </div>
                @if ($balances === [])
                    <flux:text size="sm">{{ __('No leave types set up yet.') }}@if ($edit) <flux:link :href="route('hr.leave-types')" wire:navigate>{{ __('Set them up') }}</flux:link>@endif</flux:text>
                @else
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($balances as $b)
                            <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="bal-{{ $b['type']->id }}">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-sm font-medium text-zinc-800 dark:text-zinc-100">{{ $b['type']->name }}</p>
                                    @if ($edit && $b['type']->limited())
                                        <button type="button" wire:click="startLeave({{ $b['type']->id }})" class="text-xs font-medium text-zinc-500 hover:text-zinc-900 hover:underline dark:hover:text-zinc-100">{{ __('Adjust') }}</button>
                                    @endif
                                </div>
                                @if ($b['left'] === null)
                                    <p class="mt-1 text-sm text-zinc-500">{{ __('No limit · :n days taken', ['n' => $b['taken']]) }}</p>
                                @else
                                    <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $b['left'] }}<span class="text-sm font-normal text-zinc-500"> {{ __('of :n days left', ['n' => $b['days'] + $b['carried']]) }}</span></p>
                                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                                        <div class="h-full rounded-full bg-sky-600" style="width: {{ ($b['days'] + $b['carried']) > 0 ? min(100, ($b['taken'] + $b['pending']) * 100 / ($b['days'] + $b['carried'])) : 0 }}%"></div>
                                    </div>
                                    <p class="mt-1.5 text-xs text-zinc-500">
                                        {{ __(':taken taken', ['taken' => $b['taken']]) }}@if ($b['pending']) · {{ __(':n waiting', ['n' => $b['pending']]) }}@endif @if ($b['carried']) · {{ __(':n carried over', ['n' => $b['carried']]) }}@endif @if ($b['own']) · {{ __('own days') }}@endif
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700/80 dark:bg-zinc-900 lg:col-span-2" data-test="documents">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <flux:heading class="flex items-center gap-2"><flux:icon.lock-closed variant="micro" class="text-zinc-400" />{{ __('Documents') }}</flux:heading>
                    @if ($edit)<flux:button size="sm" variant="ghost" icon="plus" wire:click="startDocument">{{ __('Add a document') }}</flux:button>@endif
                </div>
                @php $documents = $this->documents(); @endphp
                @if ($documents->isEmpty())
                    <flux:text size="sm">{{ __('No documents yet. Add the contract, certificates and teaching licence.') }}</flux:text>
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($documents as $d)
                            @php
                                $soon = $d->expires_on !== null && $d->expires_on->lte(today()->addDays(30));
                                $gone = $d->expires_on !== null && $d->expires_on->lt(today());
                            @endphp
                            <li class="flex flex-wrap items-center gap-3 py-2.5" wire:key="doc-{{ $d->id }}">
                                <flux:icon :name="str_starts_with($d->mime, 'image/') ? 'photo' : 'document-text'" variant="mini" class="size-4 text-zinc-400" />
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('staff.document', ['staff' => $s->id, 'document' => $d->id]) }}" target="_blank" class="text-sm font-medium text-zinc-900 hover:underline dark:text-zinc-100">{{ $d->label }}</a>
                                    <p class="text-xs text-zinc-500">{{ $d->kind->label() }} · {{ __('added :date', ['date' => $d->created_at->format('j M Y')]) }}</p>
                                </div>
                                @if ($d->expires_on)
                                    <flux:badge size="sm" :color="$gone ? 'red' : ($soon ? 'amber' : 'zinc')" :icon="$soon ? 'exclamation-triangle' : null">
                                        {{ $gone ? __('Expired :date', ['date' => $d->expires_on->format('j M Y')]) : __('Expires :date', ['date' => $d->expires_on->format('j M Y')]) }}
                                    </flux:badge>
                                @endif
                                @if ($edit)
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="removeDocument({{ $d->id }})" wire:confirm="{{ __('Remove :label? The file is deleted.', ['label' => $d->label]) }}" :aria-label="__('Remove :label', ['label' => $d->label])" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @else
            <section class="flex items-center gap-3 rounded-xl border border-dashed border-zinc-300 p-5 text-sm text-zinc-600 dark:border-zinc-700 dark:text-zinc-400 lg:col-span-2" data-test="private-hidden">
                <flux:icon.lock-closed class="size-5 shrink-0 text-zinc-400" />
                {{ __('Personal and pay details are private: only staff who manage HR, and :name, can see them.', ['name' => $s->first_name]) }}
            </section>
        @endif
    </div>

    @if ($edit)
        <flux:modal name="staff-leave" class="md:w-[26rem]">
            <form wire:submit="saveLeave" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('Leave days this year') }}</flux:heading>
                <flux:text size="sm">{{ __('For someone part-time or who joined during the year. Leave it at the usual number otherwise.') }}</flux:text>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><flux:input wire:model="leaveDays" :label="__('Days')" inputmode="numeric" /><flux:error name="days" /></div>
                    <div><flux:input wire:model="leaveCarried" :label="__('Carried over')" inputmode="numeric" /><flux:error name="carried" /></div>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="staff-document" class="md:w-[30rem]">
            <form wire:submit="addDocument" class="flex flex-col gap-4">
                <flux:heading size="lg">{{ __('Add a document') }}</flux:heading>
                <div>
                    <flux:select wire:model="docKind" :label="__('What it is')">
                        @foreach ($this->documentKinds() as $k)<flux:select.option :value="$k->value">{{ $k->label() }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:error name="kind" />
                </div>
                <div><flux:input wire:model="docLabel" :label="__('Name (optional)')" maxlength="120" :placeholder="__('e.g. NTC licence 2025–2028')" /><flux:error name="label" /></div>
                <div><flux:input type="date" wire:model="docExpires" :label="__('Expires (optional)')" /><flux:error name="expires_on" /></div>
                <div>
                    <flux:input type="file" wire:model="upload" :label="__('PDF or photo, up to 5 MB')" accept="application/pdf,image/jpeg,image/png,image/webp" />
                    <flux:error name="file" />
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="upload,addDocument">{{ __('Add') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="staff-file" class="md:w-[36rem]">
            <form wire:submit="save" class="flex flex-col gap-4">
                @if ($editing === 'employment')
                    <flux:heading size="lg">{{ __('Employment') }}</flux:heading>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <flux:select wire:model="form.kind" :label="__('Kind')">
                                @foreach ($this->kinds() as $k)<flux:select.option :value="$k->value">{{ $k->label() }}</flux:select.option>@endforeach
                            </flux:select>
                            <flux:error name="kind" />
                        </div>
                        <div><flux:input wire:model="form.job_title" :label="__('Job title')" maxlength="80" /><flux:error name="job_title" /></div>
                        <div><flux:input wire:model="form.department" :label="__('Department')" maxlength="60" :placeholder="__('e.g. Lower Primary')" /><flux:error name="department" /></div>
                        <div><flux:input wire:model="form.grade" :label="__('Grade')" maxlength="40" :placeholder="__('e.g. Senior Teacher')" /><flux:error name="grade" /></div>
                        <div><flux:input type="date" wire:model="form.employed_on" :label="__('Started')" /><flux:error name="employed_on" /></div>
                        <div><flux:input type="date" wire:model="form.probation_ends_on" :label="__('Probation ends')" /><flux:error name="probation_ends_on" /></div>
                        <div><flux:input type="date" wire:model="form.contract_ends_on" :label="__('Contract ends')" /><flux:error name="contract_ends_on" /></div>
                    </div>
                    <fieldset>
                        <legend class="mb-2 text-sm font-medium">{{ __('Qualifications') }}</legend>
                        <div class="flex flex-col gap-2">
                            @foreach ($form['qualifications'] ?? [] as $i => $q)
                                <div class="grid grid-cols-[1fr_1fr_5rem] gap-2" wire:key="q-{{ $i }}">
                                    <flux:input wire:model="form.qualifications.{{ $i }}.name" :placeholder="__('e.g. B.Ed. Basic Education')" :aria-label="__('Qualification')" />
                                    <flux:input wire:model="form.qualifications.{{ $i }}.institution" :placeholder="__('Institution')" :aria-label="__('Institution')" />
                                    <flux:input wire:model="form.qualifications.{{ $i }}.year" :placeholder="__('Year')" :aria-label="__('Year')" maxlength="4" inputmode="numeric" />
                                </div>
                            @endforeach
                        </div>
                        <flux:error name="qualifications" />
                    </fieldset>
                @elseif ($editing === 'personal')
                    <flux:heading size="lg">{{ __('Personal details') }}</flux:heading>
                    <flux:text size="sm">{{ __('Stored encrypted. Only staff who manage HR and the person themself can see them.') }}</flux:text>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><flux:input type="date" wire:model="form.date_of_birth" :label="__('Date of birth')" /><flux:error name="date_of_birth" /></div>
                        <div><flux:input wire:model="form.ghana_card" :label="__('Ghana Card')" placeholder="GHA-123456789-0" /><flux:error name="ghana_card" /></div>
                        <div><flux:input wire:model="form.ssnit_number" :label="__('SSNIT number')" placeholder="C123456789012" /><flux:error name="ssnit_number" /></div>
                        <div class="sm:col-span-2"><flux:textarea wire:model="form.address" :label="__('Address')" rows="2" /><flux:error name="address" /></div>
                        <div><flux:input wire:model="form.next_of_kin_name" :label="__('Next of kin')" /><flux:error name="next_of_kin_name" /></div>
                        <div><flux:input wire:model="form.next_of_kin_relationship" :label="__('Relationship')" :placeholder="__('e.g. Wife')" /><flux:error name="next_of_kin_relationship" /></div>
                        <div><flux:input wire:model="form.next_of_kin_phone" :label="__('Next of kin\'s phone')" placeholder="024 412 3456" /><flux:error name="next_of_kin_phone" /></div>
                    </div>
                @elseif ($editing === 'pay')
                    <flux:heading size="lg">{{ __('How they are paid') }}</flux:heading>
                    <flux:text size="sm">{{ __('The school pays from its own account using the payroll\'s payment list.') }}</flux:text>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <flux:select wire:model="form.pay_method" :label="__('Method')" :placeholder="__('Not set')">
                                @foreach ($this->payMethods() as $m)<flux:select.option :value="$m->value">{{ $m->label() }}</flux:select.option>@endforeach
                            </flux:select>
                            <flux:error name="pay_method" />
                        </div>
                        <div><flux:input wire:model="form.bank_name" :label="__('Bank')" :placeholder="__('e.g. GCB Bank')" /><flux:error name="bank_name" /></div>
                        <div><flux:input wire:model="form.bank_branch" :label="__('Branch')" /><flux:error name="bank_branch" /></div>
                        <div><flux:input wire:model="form.bank_account" :label="__('Account number')" inputmode="numeric" /><flux:error name="bank_account" /></div>
                        <div><flux:input wire:model="form.momo_number" :label="__('Mobile money number')" placeholder="024 412 3456" /><flux:error name="momo_number" /></div>
                    </div>
                @endif
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
