<?php

namespace App\Actions\Paystack;

use App\Enums\PaystackTransactionStatus;
use App\Enums\PermissionKey;
use App\Models\PaystackTransaction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * A bursar closes a Paystack transaction that needed attention (amount mismatch, a payment
 * Paystack later reversed, a failed start) with a note on what was done. Resolving records
 * nothing in the ledger: any payment or reversal is done through the usual screens first.
 * Logged with the note.
 */
class ResolvePaystackAttention
{
    public function handle(User $user, PaystackTransaction $transaction, string $note): PaystackTransaction
    {
        if (! $user->can(PermissionKey::FeesManage->value) && ! $user->can(PermissionKey::PaymentsRecord->value)) {
            throw new AuthorizationException('Only finance staff resolve Paystack checks.');
        }
        if ($transaction->attention === null || $transaction->resolved_at !== null) {
            throw ValidationException::withMessages(['note' => 'This transaction does not need attention.']);
        }
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw ValidationException::withMessages(['note' => 'Say what was done, e.g. "Paystack confirmed; parent refunded by the bank".']);
        }

        $transaction->forceFill(['resolved_at' => now(), 'resolved_by' => $user->id, 'resolution' => mb_substr($note, 0, 500)])->save();

        activity('payments')->causedBy($user)->performedOn($transaction)->event('paystack_resolved')
            ->withProperties(['reference' => $transaction->reference, 'attention' => $transaction->attention, 'resolution' => $transaction->resolution])
            ->log("Paystack check resolved: {$transaction->reference}");

        return $transaction;
    }

    /**
     * Transactions still needing a bursar: flagged and not resolved.
     *
     * @return Builder<PaystackTransaction>
     */
    public static function open(): Builder
    {
        return PaystackTransaction::query()->whereNotNull('attention')->whereNull('resolved_at')
            ->whereIn('status', [PaystackTransactionStatus::Attention->value, PaystackTransactionStatus::Failed->value, PaystackTransactionStatus::Success->value]);
    }
}
