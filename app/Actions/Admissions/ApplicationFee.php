<?php

namespace App\Actions\Admissions;

use App\Actions\Paystack\InitialisePaystackPayment;
use App\Enums\PaymentMethod;
use App\Enums\PermissionKey;
use App\Models\AdmissionApplication;
use App\Models\PaystackTransaction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The application fee (online admissions, step 3, Obed's choice A): started online by the
 * parent from their tracking page, confirmed when Paystack says so (SettlePaystackTransaction),
 * or recorded at the office by staff who record payments. It is kept on the application and
 * never reaches a student's fee account.
 */
class ApplicationFee
{
    public function __construct(private InitialisePaystackPayment $initialise) {}

    /**
     * @return array{transaction: PaystackTransaction, authorization_url: string}
     */
    public function startOnline(AdmissionApplication $application, string $returnUrl): array
    {
        $this->assertDue($application);

        return $this->initialise->forApplication($application, $returnUrl);
    }

    /**
     * Paystack confirmed it (called inside SettlePaystackTransaction's database transaction).
     */
    public function paidOnline(AdmissionApplication $application, PaystackTransaction $transaction): void
    {
        if ($application->fee_paid_at !== null) {
            return; // paid already, e.g. at the office the same day: a bursar sees it on Paystack checks
        }
        $application->forceFill(['fee_paid_at' => now(), 'fee_method' => PaymentMethod::Paystack->value, 'fee_reference' => $transaction->reference])->save();
        activity('admissions')->performedOn($application)->event('fee_paid')
            ->withProperties(['method' => 'paystack', 'reference' => $transaction->reference, 'amount' => $transaction->amount->pesewas])->log('application fee paid online');
    }

    /**
     * Paid at the school office: cash, mobile money or a bank deposit (with its reference).
     */
    public function recordAtOffice(User $by, AdmissionApplication $application, string $method, string $reference = ''): AdmissionApplication
    {
        if (! $by->can(PermissionKey::PaymentsRecord->value)) {
            throw new AuthorizationException('Only staff who record payments can record an application fee.');
        }
        $method = PaymentMethod::tryFrom($method);
        if ($method === null || $method === PaymentMethod::Paystack) {
            throw ValidationException::withMessages(['fee_method' => 'Choose cash, mobile money or bank.']);
        }
        $reference = trim($reference);
        if ($method !== PaymentMethod::Cash && $reference === '') {
            throw ValidationException::withMessages(['fee_reference' => "Enter the {$method->referenceLabel()}."]);
        }
        if (mb_strlen($reference) > 60) {
            throw ValidationException::withMessages(['fee_reference' => 'Keep the reference under 60 characters.']);
        }

        return DB::transaction(function () use ($by, $application, $method, $reference): AdmissionApplication {
            $application = AdmissionApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            $this->assertDue($application);
            $application->forceFill([
                'fee_paid_at' => now(), 'fee_method' => $method->value, 'fee_reference' => $reference === '' ? null : $reference, 'fee_recorded_by' => $by->id,
            ])->save();
            activity('admissions')->performedOn($application)->causedBy($by)->event('fee_paid')
                ->withProperties(['method' => $method->value, 'reference' => $reference, 'amount' => $application->fee->pesewas])->log('application fee paid at the office');

            return $application;
        });
    }

    private function assertDue(AdmissionApplication $application): void
    {
        if ($application->fee->isZero()) {
            throw ValidationException::withMessages(['fee' => 'This application has no fee.']);
        }
        if ($application->fee_paid_at !== null) {
            throw ValidationException::withMessages(['fee' => 'The application fee is already paid.']);
        }
        if ($application->status->isClosed()) {
            throw ValidationException::withMessages(['fee' => 'This application is closed.']);
        }
    }
}
