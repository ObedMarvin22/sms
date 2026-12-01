@php($intake = $this->intake)
<div class="flex flex-col gap-6">
    @if ($done)
        {{-- Sent: the reference and the private link, shown once. --}}
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 text-center sm:p-8" data-test="application-sent">
            <div class="mx-auto mb-4 grid size-14 place-items-center rounded-full text-white" style="background: var(--school)">
                <flux:icon.check class="size-7" />
            </div>
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('Application received') }}</h1>
            <p class="mt-2 text-zinc-600">{{ __('Your reference is') }}</p>
            <p class="mt-1 font-mono text-xl font-semibold tracking-wide" data-test="reference">{{ $done['reference'] }}</p>
            @if ($done['fee'])
                <p class="mx-auto mt-4 max-w-md rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('The application fee is :fee. You can pay it from the link below, or at the school office.', ['fee' => $done['fee']]) }}</p>
            @endif
            <p class="mx-auto mt-4 max-w-md text-sm text-zinc-600">{{ __('Keep this link to see how the application is going. Anyone with it can see the application, so do not share it.') }}</p>
            <a href="{{ $done['url'] }}" class="mt-4 inline-flex items-center justify-center rounded-xl px-5 py-3 font-semibold text-white" style="background: var(--school)" data-test="track-link">{{ __('Follow the application') }}</a>
            <p class="mt-3 break-all text-xs text-zinc-400">{{ $done['url'] }}</p>
        </section>
    @elseif ($this->intakes->isEmpty())
        <section class="rounded-2xl border border-zinc-200 bg-white p-8 text-center" data-test="closed">
            <h1 class="text-2xl font-semibold tracking-tight">{{ __('Applications are closed') }}</h1>
            <p class="mt-2 text-zinc-600">{{ __('The school is not taking applications at the moment. Please check again later or contact the school office.') }}</p>
        </section>
    @else
        <div>
            <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Apply for a place') }}</h1>
            <p class="mt-1 text-zinc-600">{{ __('It takes about ten minutes. Have the documents ready as photos or PDFs.') }}</p>
        </div>

        <form wire:submit="submit" class="flex flex-col gap-6" novalidate>
            <flux:error name="form" />
            {{-- A field people never see; robots fill it in. --}}
            <div class="hidden" aria-hidden="true"><label>Website <input type="text" wire:model="form.website" tabindex="-1" autocomplete="off"></label></div>

            {{-- 1. The class --}}
            <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6">
                <h2 class="mb-4 font-semibold"><span class="me-2 text-zinc-400">1</span>{{ __('Which class') }}</h2>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($this->intakes as $option)
                        <label wire:key="intake-{{ $option->id }}" class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition has-checked:border-[var(--school)] has-checked:bg-zinc-50 has-focus-visible:ring-2 has-focus-visible:ring-[var(--school)]" data-test="intake-option">
                            <input type="radio" wire:model.live="form.admission_intake_id" value="{{ $option->id }}" class="mt-1 accent-[var(--school)]">
                            <span>
                                <span class="block font-medium">{{ $option->schoolClass->name }}, {{ $option->entry_year }}</span>
                                <span class="block text-sm text-zinc-500">{{ __('Closes :date', ['date' => $option->closes_on->format('j M Y')]) }}{{ $option->fee->isZero() ? '' : ' · '.__('fee :fee', ['fee' => $option->fee->format()]) }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <flux:error name="admission_intake_id" />
                @if ($intake?->note)
                    <p class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-700">{{ $intake->note }}</p>
                @endif
            </section>

            {{-- 2. The child --}}
            <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6">
                <h2 class="mb-4 font-semibold"><span class="me-2 text-zinc-400">2</span>{{ __('The child') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><flux:input wire:model="form.first_name" :label="__('First name')" autocomplete="off" /><flux:error name="first_name" /></div>
                    <div><flux:input wire:model="form.last_name" :label="__('Surname')" autocomplete="off" /><flux:error name="last_name" /></div>
                    <div><flux:input wire:model="form.other_names" :label="__('Other names (optional)')" autocomplete="off" /><flux:error name="other_names" /></div>
                    <div><flux:input type="date" wire:model="form.date_of_birth" :label="__('Date of birth')" /><flux:error name="date_of_birth" /></div>
                    <div>
                        <flux:radio.group wire:model="form.gender" :label="__('Girl or boy')" variant="segmented">
                            @foreach ($this->genders() as $gender)
                                <flux:radio :value="$gender->value" :label="$gender === \App\Enums\Gender::Female ? __('Girl') : __('Boy')" />
                            @endforeach
                        </flux:radio.group>
                        <flux:error name="gender" />
                    </div>
                    <div><flux:input wire:model="form.previous_school" :label="__('Previous school (optional)')" /><flux:error name="previous_school" /></div>
                    @if ($this->programmes->isNotEmpty())
                        <div class="sm:col-span-2">
                            <flux:select wire:model="form.programme_id" :label="__('Programme')">
                                <flux:select.option value="">{{ __('Choose a programme') }}</flux:select.option>
                                @foreach ($this->programmes as $programme)
                                    <flux:select.option :value="$programme->id">{{ $programme->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:error name="programme_id" />
                        </div>
                    @endif
                </div>
            </section>

            {{-- 3. The parent, with the phone confirmed --}}
            <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6">
                <h2 class="mb-4 font-semibold"><span class="me-2 text-zinc-400">3</span>{{ __('You') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><flux:input wire:model="form.guardian_name" :label="__('Your full name')" autocomplete="name" /><flux:error name="guardian_name" /></div>
                    <div>
                        <flux:select wire:model="form.relationship" :label="__('You are the child\'s')">
                            <flux:select.option value="">{{ __('Choose') }}</flux:select.option>
                            @foreach ($this->relationships() as $relationship)
                                <flux:select.option :value="$relationship->value">{{ $relationship->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="relationship" />
                    </div>
                    <div><flux:input type="email" wire:model="form.email" :label="__('Email (optional)')" autocomplete="email" /><flux:error name="email" /></div>
                    <div><flux:input wire:model="form.address" :label="__('Home address (optional)')" autocomplete="street-address" /><flux:error name="address" /></div>
                </div>

                <div class="mt-5 rounded-xl bg-zinc-50 p-4" data-test="phone-check">
                    @if ($confirmedPhone && $confirmedPhone === $form['phone'])
                        <p class="flex items-center gap-2 text-sm font-medium text-green-700" data-test="phone-confirmed"><flux:icon.check-circle variant="mini" /> {{ __(':phone is confirmed.', ['phone' => $form['phone']]) }}</p>
                    @else
                        <div class="flex flex-wrap items-end gap-2">
                            <div class="min-w-48 flex-1"><flux:input type="tel" wire:model.blur="form.phone" :label="__('Your phone number')" placeholder="024 412 3456" autocomplete="tel" /></div>
                            <flux:button wire:click="sendCode" data-test="send-code">{{ $codeSent ? __('Send again') : __('Send me a code') }}</flux:button>
                        </div>
                        <flux:error name="phone" />
                        @if ($codeSent)
                            <div class="mt-3 flex flex-wrap items-end gap-2">
                                <div class="w-40"><flux:input wire:model="code" :label="__('Code from the SMS')" inputmode="numeric" maxlength="6" autocomplete="one-time-code" /></div>
                                <flux:button wire:click="confirmCode" data-test="confirm-code">{{ __('Confirm') }}</flux:button>
                            </div>
                            <flux:error name="code" />
                        @else
                            <flux:text size="sm" class="mt-2">{{ __('We text you a code to make sure the number is yours. The school uses it to reach you about the application.') }}</flux:text>
                        @endif
                    @endif
                </div>
            </section>

            {{-- 4. Documents --}}
            @if ($intake && $intake->documents !== [])
                <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6">
                    <h2 class="mb-1 font-semibold"><span class="me-2 text-zinc-400">4</span>{{ __('Documents') }}</h2>
                    <p class="mb-4 text-sm text-zinc-500">{{ __('A clear photo or a PDF, up to 5 MB each.') }}</p>
                    <div class="flex flex-col gap-4">
                        @foreach ($intake->documents as $i => $label)
                            <div wire:key="doc-{{ $intake->id }}-{{ $i }}" data-test="document-field">
                                <label for="document-{{ $i }}" class="text-sm font-medium">{{ $label }}</label>
                                <input id="document-{{ $i }}" type="file" wire:model="files.{{ $i }}" accept="image/jpeg,image/png,image/webp,application/pdf" class="mt-1 block w-full text-sm file:me-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2">
                                <div wire:loading wire:target="files.{{ $i }}" class="mt-1 text-xs text-zinc-500">{{ __('Uploading…') }}</div>
                                <flux:error name="documents.{{ $i }}" />
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <div class="flex flex-col items-stretch gap-2 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-zinc-500">{{ __('By sending, you agree the school may use these details to consider the application.') }}</p>
                <button type="submit" class="rounded-xl px-6 py-3 font-semibold text-white transition hover:opacity-90 focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-60" style="background: var(--school)" wire:loading.attr="disabled" wire:target="submit" data-test="submit">
                    <span wire:loading.remove wire:target="submit">{{ __('Send the application') }}</span>
                    <span wire:loading wire:target="submit">{{ __('Sending…') }}</span>
                </button>
            </div>
        </form>
    @endif
</div>
