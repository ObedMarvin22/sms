@php($actions = ['invited' => __('Invite for interview or test'), 'offered' => __('Offer a place'), 'waitlisted' => __('Waiting list'), 'declined' => __('Decline')])
<div class="flex max-w-5xl flex-col gap-6">
    <div>
        <flux:link :href="route('admissions.applications')" wire:navigate class="text-sm">{{ __('All applications') }}</flux:link>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-4">
            <div>
                <flux:text class="font-mono">{{ $application->reference }}</flux:text>
                <flux:heading size="xl">{{ $application->child_name }}</flux:heading>
                <flux:text>{{ $application->intake->schoolClass->name }}, {{ $application->intake->entry_year }}@if ($application->programme) · {{ $application->programme->name }}@endif</flux:text>
            </div>
            <flux:badge size="lg" data-test="current-status">{{ $application->status->label() }}</flux:badge>
        </div>
    </div>

    @if ($this->canDecide() && $this->moves() !== [])
        <div class="flex flex-wrap gap-2" data-test="moves">
            @foreach ($this->moves() as $to)
                <flux:button :variant="$to === \App\Enums\ApplicationStatus::Offered ? 'primary' : 'filled'" wire:click="startMove('{{ $to->value }}')">{{ $to === $application->status ? __('Change the interview time') : $actions[$to->value] }}</flux:button>
            @endforeach
        </div>
    @endif

    @if ($application->status === \App\Enums\ApplicationStatus::Accepted && $this->canDecide())
        @php($notYet = \App\Actions\Admissions\AdmitApplicant::notYet($application))
        <section class="rounded-xl border border-green-300 bg-green-50/60 p-4 dark:border-green-800 dark:bg-green-950/30" data-test="admit">
            <flux:heading size="sm">{{ __('The parent accepted the place') }}</flux:heading>
            @if ($notYet)
                <flux:text size="sm" class="mt-1">{{ $notYet }}</flux:text>
            @else
                <flux:text size="sm" class="mt-1">{{ __('Admitting makes the student with the school\'s admission number, adds the parent as a guardian, and enrols the child.') }}</flux:text>
                <div class="mt-3 flex flex-wrap items-end gap-2">
                    <flux:select wire:model="streamId" :label="__('Stream')" class="w-40">
                        @foreach ($this->streams() as $stream)
                            <flux:select.option :value="$stream->id">{{ $stream->full_name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button variant="primary" wire:click="admit" wire:confirm="{{ __('Admit :name now?', ['name' => $application->child_name]) }}" data-test="admit-button">{{ __('Admit') }}</flux:button>
                </div>
                <flux:error name="stream_id" />
            @endif
            <flux:error name="admit" />
        </section>
    @elseif ($application->status === \App\Enums\ApplicationStatus::Admitted && $application->student_id)
        <flux:callout icon="check-circle" color="green">
            <flux:callout.text>
                {{ __('Admitted.') }} <flux:link :href="route('students.show', $application->student_id)" wire:navigate>{{ __('Open the student\'s record') }}</flux:link>
            </flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm" class="mb-3">{{ __('The child') }}</flux:heading>
            <dl class="grid grid-cols-[9rem_1fr] gap-y-1.5 text-sm">
                <dt class="text-zinc-500">{{ __('Name') }}</dt><dd>{{ trim($application->first_name.' '.$application->other_names.' '.$application->last_name) }}</dd>
                <dt class="text-zinc-500">{{ __('Date of birth') }}</dt><dd>{{ $application->date_of_birth->format('j M Y') }} ({{ __(':age years', ['age' => $application->date_of_birth->age]) }})</dd>
                <dt class="text-zinc-500">{{ __('Gender') }}</dt><dd>{{ $application->gender->label() }}</dd>
                <dt class="text-zinc-500">{{ __('Previous school') }}</dt><dd>{{ $application->previous_school ?? '—' }}</dd>
            </dl>
        </section>
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm" class="mb-3">{{ __('The parent') }}</flux:heading>
            <dl class="grid grid-cols-[9rem_1fr] gap-y-1.5 text-sm">
                <dt class="text-zinc-500">{{ __('Name') }}</dt><dd>{{ $application->guardian_name }} ({{ $application->relationship->label() }})</dd>
                <dt class="text-zinc-500">{{ __('Phone') }}</dt><dd>{{ $application->phone }} <flux:badge size="sm" color="green">{{ __('confirmed') }}</flux:badge></dd>
                <dt class="text-zinc-500">{{ __('Email') }}</dt><dd>{{ $application->email ?? '—' }}</dd>
                <dt class="text-zinc-500">{{ __('Address') }}</dt><dd>{{ $application->address ?? '—' }}</dd>
            </dl>
        </section>
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="sm" class="mb-3">{{ __('Documents') }}</flux:heading>
            @forelse ($application->documents as $document)
                <div class="flex items-center justify-between gap-3 border-b border-zinc-100 py-1.5 text-sm last:border-0 dark:border-zinc-800" data-test="document">
                    <span>{{ $document->label }}</span>
                    @if ($document->path)
                        <flux:link :href="route('admissions.document', ['application' => $application->id, 'document' => $document->id])" target="_blank">{{ __('Open') }}</flux:link>
                    @else
                        <flux:text size="sm">{{ __('Removed') }}</flux:text>
                    @endif
                </div>
            @empty
                <flux:text size="sm">{{ __('No documents were asked for.') }}</flux:text>
            @endforelse
        </section>
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="fee">
            <flux:heading size="sm" class="mb-3">{{ __('Application fee') }}</flux:heading>
            @if ($application->fee->isZero())
                <flux:text size="sm">{{ __('No fee for this class.') }}</flux:text>
            @elseif ($application->fee_paid_at)
                <flux:text size="sm">
                    {{ __(':amount paid :date by :method', ['amount' => $application->fee->format(), 'date' => $application->fee_paid_at->format('j M Y'), 'method' => \App\Enums\PaymentMethod::from($application->fee_method)->label()]) }}@if ($application->fee_reference), {{ $application->fee_reference }}@endif.
                </flux:text>
            @else
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <flux:text size="sm">{{ __(':amount, not paid yet.', ['amount' => $application->fee->format()]) }}</flux:text>
                    @if ($this->canRecordFee() && ! $application->status->isClosed())
                        <flux:button size="sm" x-on:click="$flux.modal('fee').show()">{{ __('Paid at the office') }}</flux:button>
                    @endif
                </div>
            @endif
        </section>
    </div>

    @if ($application->interview_at || $application->status_note)
        <flux:callout icon="calendar-days">
            <flux:callout.text>
                @if ($application->interview_at){{ __('Interview or test: :when.', ['when' => $application->interview_at->format('l j F Y, H:i')]) }} @endif
                @if ($application->status_note){{ __('Note to the parent: :note', ['note' => $application->status_note]) }}@endif
            </flux:callout.text>
        </flux:callout>
    @endif

    <section class="flex flex-col gap-1">
        <flux:heading size="sm" class="mb-1">{{ __('History') }}</flux:heading>
        <div class="text-sm text-zinc-600 dark:text-zinc-400">
            <div>{{ $application->submitted_at->format('j M Y, H:i') }}: {{ __('sent by :name', ['name' => $application->guardian_name]) }}</div>
            @foreach ($this->history() as $entry)
                <div>{{ $entry->created_at?->format('j M Y, H:i') }}: {{ $entry->description }}@if ($entry->causer) ({{ $entry->causer->name }})@endif</div>
            @endforeach
        </div>
    </section>

    <flux:modal name="move" class="md:w-[30rem]">
        <form wire:submit="confirmMove" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $actions[$move] ?? '' }}</flux:heading>
            @if ($move === 'invited')
                <div>
                    <flux:input type="datetime-local" wire:model="interviewAt" :label="__('When')" />
                    <flux:error name="interview_at" />
                </div>
            @endif
            <div>
                <flux:textarea wire:model="note" rows="3" :label="__('Note for the parent (optional)')" :placeholder="$move === 'invited' ? __('e.g. Bring the child\'s last report card.') : ''" />
                <flux:error name="note" />
            </div>
            <flux:error name="status" />
            <flux:text size="sm">{{ __('The parent sees this on their application page, and by email if they gave one.') }}</flux:text>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Confirm') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="fee" class="md:w-[26rem]">
        <form wire:submit="recordFee" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ __('Fee paid at the office') }}</flux:heading>
            <flux:radio.group wire:model.live="feeMethod" variant="segmented" :label="__('How')">
                @foreach ($this->officeMethods() as $method)
                    <flux:radio :value="$method->value" :label="$method->label()" />
                @endforeach
            </flux:radio.group>
            <flux:error name="fee_method" />
            @if ($feeMethod !== 'cash')
                <div>
                    <flux:input wire:model="feeReference" :label="__('Reference')" />
                    <flux:error name="fee_reference" />
                </div>
            @endif
            <flux:error name="fee" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Mark paid') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
