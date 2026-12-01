<x-layouts::auth :title="__('Payment')">
    <div class="flex flex-col gap-4 text-center" data-test="paystack-return">
        <flux:heading size="xl">{{ $school->name }}</flux:heading>

        @switch($transaction->status)
            @case(\App\Enums\PaystackTransactionStatus::Success)
                <flux:callout variant="success" icon="check-circle">
                    <flux:callout.heading>{{ __('Payment received') }}</flux:callout.heading>
                    @if ($transaction->lines->count() > 1)
                        <flux:callout.text>{{ __(':amount for :names.', ['amount' => $transaction->amount->format(), 'names' => $transaction->childNames()]) }}</flux:callout.text>
                        <ul class="mt-1 text-sm" data-test="receipts">
                            @foreach ($transaction->lines as $line)
                                <li>{{ __(':name: :amount, receipt :number', ['name' => $line->student->first_name, 'amount' => $line->amount->format(), 'number' => $line->payment?->receipt_number]) }}</li>
                            @endforeach
                        </ul>
                    @else
                        <flux:callout.text>
                            {{ __(':amount for :name. Receipt :number.', [
                                'amount' => $transaction->amount->format(),
                                'name' => $transaction->childNames(),
                                'number' => $transaction->payment?->receipt_number,
                            ]) }}
                        </flux:callout.text>
                    @endif
                </flux:callout>
                @break
            @case(\App\Enums\PaystackTransactionStatus::Failed)
                <flux:callout variant="danger" icon="x-circle">
                    <flux:callout.heading>{{ __('The payment did not go through') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('No money was taken. You can try again.') }}</flux:callout.text>
                </flux:callout>
                @break
            @default
                <flux:callout icon="clock">
                    <flux:callout.heading>{{ __('We are confirming your payment') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('This can take a few minutes. The school will send a receipt once it is confirmed; you do not need to pay again.') }}</flux:callout.text>
                </flux:callout>
        @endswitch

        <flux:text size="sm">{{ __('Reference') }}: <span class="font-mono">{{ $transaction->reference }}</span></flux:text>

        <flux:button variant="primary" :href="route('parent.app').($transaction->student_id ? '#/children/'.$transaction->student_id : '#/')" data-test="back-to-parent-app">
            {{ __('Back to the parent app') }}
        </flux:button>
    </div>
</x-layouts::auth>
