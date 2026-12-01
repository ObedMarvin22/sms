<?php

namespace App\Actions\Paystack;

use App\Actions\Admissions\ApplicationFee;
use App\Actions\Payments\RecordPayment;
use App\Enums\PaymentMethod;
use App\Enums\PaystackTransactionStatus;
use App\Models\AdmissionApplication;
use App\Models\PaystackTransaction;
use App\Services\Paystack\PaystackClient;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Asks Paystack what happened to a transaction and acts on the answer, never on a webhook alone:
 *
 * - paid, right amount and currency, not yet recorded: record a payment for each child on it
 *   (receipt, ledger, guardian notice) through RecordPayment, once, all or none (Parent app 2:
 *   one payment for several children gives each child their own receipt);
 * - paid but the amount or currency differs: flag for a bursar, record nothing;
 * - failed or abandoned before we recorded it: mark failed;
 * - no longer successful after we recorded it: flag for a bursar (never reversed silently).
 *
 * Safe to call any number of times: the transaction row is locked and a recorded payment ends it.
 */
class SettlePaystackTransaction
{
    public function __construct(private PaystackClient $paystack, private RecordPayment $recordPayment) {}

    public function handle(PaystackTransaction $transaction): PaystackTransaction
    {
        $data = $this->paystack->verify($transaction->reference);

        return DB::transaction(function () use ($transaction, $data): PaystackTransaction {
            $transaction = PaystackTransaction::with(['student', 'lines.payment', 'lines.student'])->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $transaction->forceFill(['gateway_response' => $data, 'verified_at' => now()]);

            $status = (string) ($data['status'] ?? '');
            $amount = (int) ($data['amount'] ?? -1);
            $currency = (string) ($data['currency'] ?? '');

            if ($transaction->payment_id !== null || ($transaction->admission_application_id !== null && $transaction->status === PaystackTransactionStatus::Success)) {
                if ($status !== 'success') {
                    $transaction->forceFill(['status' => PaystackTransactionStatus::Attention,
                        'attention' => $transaction->admission_application_id !== null
                            ? "Paystack now reports \"{$status}\" but the application fee was marked paid. Check with Paystack, then correct the application."
                            : "Paystack now reports \"{$status}\" but {$this->receipts($transaction)} issued. Check with Paystack before reversing."]);
                }
                $transaction->save();

                return $transaction;
            }

            if ($status !== 'success') {
                if (in_array($status, ['failed', 'abandoned', 'reversed'], true)) {
                    $transaction->forceFill(['status' => PaystackTransactionStatus::Failed]);
                }
                $transaction->save();

                return $transaction;
            }

            if ($currency !== 'GHS' || $amount !== $transaction->total->pesewas) {
                $paid = $currency === 'GHS' ? Money::pesewas(max(0, $amount))->format() : "{$amount} {$currency}";
                $transaction->forceFill(['status' => PaystackTransactionStatus::Attention,
                    'attention' => "Paystack received {$paid} but {$transaction->total->format()} was expected. Nothing was recorded."])->save();

                return $transaction;
            }

            // An application fee (Sprint 11): kept on the application; no student, no ledger.
            if ($transaction->admission_application_id !== null) {
                $application = AdmissionApplication::whereKey($transaction->admission_application_id)->lockForUpdate()->first();
                if ($application !== null) {
                    app(ApplicationFee::class)->paidOnline($application, $transaction);
                }
                $transaction->forceFill(['status' => PaystackTransactionStatus::Success, 'attention' => null])->save();

                return $transaction;
            }

            $paidAt = is_string($data['paid_at'] ?? null) ? CarbonImmutable::parse($data['paid_at']) : CarbonImmutable::now();
            $lines = $transaction->linesOrSingle();
            $several = $lines->count() > 1;
            $first = null;
            foreach ($lines->values() as $i => $line) {
                $payment = $this->recordPayment->handle(null, $line->student, [
                    'amount' => $line->amount->plain(),
                    'method' => PaymentMethod::Paystack->value,
                    // Payment references are unique, so each child's receipt gets its own.
                    'reference' => $several ? "{$transaction->reference}-".($i + 1) : $transaction->reference,
                    'paid_on' => $paidAt->min(CarbonImmutable::today())->toDateString(),
                    'note' => $this->note($transaction, $several),
                ]);
                $line->forceFill(['payment_id' => $payment->id])->save();
                $first ??= $payment;
            }

            $transaction->forceFill(['status' => PaystackTransactionStatus::Success, 'payment_id' => $first?->id, 'attention' => null])->save();

            return $transaction;
        });
    }

    private function note(PaystackTransaction $transaction, bool $several): ?string
    {
        $parts = [];
        if ($several) {
            $parts[] = "Part of one online payment of {$transaction->amount->format()} for {$transaction->childNames()}.";
        }
        if (! $transaction->charge->isZero()) {
            $parts[] = "Online charge of {$transaction->charge->format()} paid by the parent.";
        }

        return $parts === [] ? null : mb_substr(implode(' ', $parts), 0, 255);
    }

    /**
     * "receipt R-2026-0001 was" or "receipts R-2026-0001, R-2026-0002 were".
     */
    private function receipts(PaystackTransaction $transaction): string
    {
        $numbers = $transaction->lines->map(fn ($line) => $line->payment?->receipt_number)->filter()->values();
        if ($numbers->isEmpty()) {
            $numbers = collect([$transaction->payment?->receipt_number])->filter();
        }

        return $numbers->count() > 1 ? 'receipts '.$numbers->join(', ').' were' : "receipt {$numbers->first()} was";
    }
}
