@php($status = $application->status)
<div class="flex flex-col gap-6">
    <div>
        <p class="font-mono text-sm text-zinc-500">{{ $application->reference }}</p>
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ $application->child_name }}</h1>
        <p class="mt-1 text-zinc-600">{{ $application->intake->schoolClass->name }}, {{ $application->intake->entry_year }}@if ($application->programme) · {{ $application->programme->name }}@endif</p>
    </div>

    <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6" data-test="status">
        <p class="text-sm text-zinc-500">{{ __('Where it stands') }}</p>
        <p class="mt-1 text-xl font-semibold" style="color: var(--school)">{{ $status->label() }}</p>
        <p class="mt-2 text-zinc-700">
            @switch($status)
                @case(\App\Enums\ApplicationStatus::Submitted)
                    {{ __('The school has your application and will be in touch. You do not need to do anything now.') }}
                    @break
                @case(\App\Enums\ApplicationStatus::Withdrawn)
                    {{ __('You withdrew this application.') }}
                    @break
                @default
                    {{ \App\Actions\Admissions\ChangeApplicationStatus::message($application) }}
            @endswitch
        </p>
        @if ($application->status_note)
            <p class="mt-2 text-zinc-700">{{ $application->status_note }}</p>
        @endif
        @if ($status === \App\Enums\ApplicationStatus::Offered)
            <div class="mt-4 flex flex-wrap gap-2" data-test="answer-offer">
                <button type="button" wire:click="accept" wire:confirm="{{ __('Accept the place for :name?', ['name' => $application->first_name]) }}" class="rounded-xl px-5 py-2.5 font-semibold text-white transition hover:opacity-90" style="background: var(--school)">{{ __('Accept the place') }}</button>
                <button type="button" wire:click="decline" wire:confirm="{{ __('Decline the place? The school will offer it to another child.') }}" class="rounded-xl border border-zinc-300 px-5 py-2.5 font-semibold text-zinc-700 hover:bg-zinc-50">{{ __('Decline') }}</button>
            </div>
        @elseif ($status === \App\Enums\ApplicationStatus::Accepted)
            <p class="mt-3 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ __('You accepted the place. The school will admit :name and tell you when the parent app is ready to use.', ['name' => $application->first_name]) }}</p>
        @elseif ($status === \App\Enums\ApplicationStatus::Admitted)
            <p class="mt-3 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">{{ __(':name is admitted. Open the parent app and tap "Get started" with this phone number to follow attendance, fees and results.', ['name' => $application->first_name]) }}</p>
            <a href="{{ route('parent.app') }}" class="mt-3 inline-flex rounded-xl px-5 py-2.5 font-semibold text-white" style="background: var(--school)">{{ __('Open the parent app') }}</a>
        @endif
        @error('status')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror

        @if ($application->intake->note && ! $status->isClosed())
            <p class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-700">{{ $application->intake->note }}</p>
        @endif
    </section>

    @unless ($application->fee->isZero())
        <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6" data-test="fee">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm text-zinc-500">{{ __('Application fee') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums">{{ $application->fee->format() }}</p>
                </div>
                @if ($application->fee_paid_at)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-green-50 px-3 py-1 text-sm font-medium text-green-700" data-test="fee-paid">
                        <flux:icon.check-circle variant="mini" /> {{ __('Paid :date', ['date' => $application->fee_paid_at->format('j M Y')]) }}
                    </span>
                @elseif (! $application->status->isClosed())
                    <button type="button" wire:click="pay" wire:loading.attr="disabled" class="rounded-xl px-5 py-2.5 font-semibold text-white transition hover:opacity-90 disabled:opacity-60" style="background: var(--school)" data-test="pay-fee">
                        <span wire:loading.remove wire:target="pay">{{ __('Pay by card or mobile money') }}</span>
                        <span wire:loading wire:target="pay">{{ __('Opening Paystack…') }}</span>
                    </button>
                @endif
            </div>
            @error('fee')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
            @if (! $application->fee_paid_at && ! $application->status->isClosed())
                <p class="mt-2 text-sm text-zinc-500">{{ __('You can also pay at the school office. Give your reference.') }}</p>
            @endif
        </section>
    @endunless

    <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6">
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-zinc-500">{{ __('Sent') }}</dt><dd class="font-medium">{{ $application->submitted_at->format('j M Y, H:i') }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Applied by') }}</dt><dd class="font-medium">{{ $application->guardian_name }}, {{ $application->phone }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Date of birth') }}</dt><dd class="font-medium">{{ $application->date_of_birth->format('j M Y') }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Documents') }}</dt><dd class="font-medium">{{ $application->documents->pluck('label')->implode(', ') ?: '—' }}</dd></div>
        </dl>
    </section>

    <p class="text-center text-sm text-zinc-500">{{ __('Questions? Contact the school office and give your reference.') }}</p>
    @unless ($status->isClosed())
        <p class="text-center"><button type="button" wire:click="withdraw" wire:confirm="{{ __('Withdraw this application? This cannot be undone.') }}" class="text-sm text-zinc-500 underline hover:text-red-600" data-test="withdraw">{{ __('Withdraw the application') }}</button></p>
    @endunless
</div>
