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
                    {{ __('The school will be in touch about the next step.') }}
            @endswitch
        </p>
        @if ($application->intake->note && ! $status->isClosed())
            <p class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-700">{{ $application->intake->note }}</p>
        @endif
    </section>

    <section class="rounded-2xl border border-zinc-200 bg-white p-5 sm:p-6">
        <dl class="grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-zinc-500">{{ __('Sent') }}</dt><dd class="font-medium">{{ $application->submitted_at->format('j M Y, H:i') }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Applied by') }}</dt><dd class="font-medium">{{ $application->guardian_name }}, {{ $application->phone }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Date of birth') }}</dt><dd class="font-medium">{{ $application->date_of_birth->format('j M Y') }}</dd></div>
            <div><dt class="text-zinc-500">{{ __('Documents') }}</dt><dd class="font-medium">{{ $application->documents->pluck('label')->implode(', ') ?: '—' }}</dd></div>
        </dl>
    </section>

    <p class="text-center text-sm text-zinc-500">{{ __('Questions? Contact the school office and give your reference.') }}</p>
</div>
