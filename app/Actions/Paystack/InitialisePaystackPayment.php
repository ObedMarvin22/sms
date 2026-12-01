<?php

namespace App\Actions\Paystack;

use App\Actions\Fees\FeeRules;
use App\Enums\PaystackTransactionStatus;
use App\Models\AdmissionApplication;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PaystackTransaction;
use App\Models\Student;
use App\Models\User;
use App\Services\Paystack\PaystackClient;
use App\Services\Paystack\PaystackException;
use App\Support\Money\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starts an online payment for one child or several (Parent app 2): stores the attempt under a
 * unique reference, with a line per child, and asks Paystack for one payment page, with the
 * school's subaccount so the money settles to the school. Paystack's charge, when the school
 * passes it on, is worked out once on the total. Used by the parent app and by staff.
 */
class InitialisePaystackPayment
{
    public function __construct(private CurrentSchool $currentSchool, private PaystackClient $paystack) {}

    /**
     * @return array{transaction: PaystackTransaction, authorization_url: string}
     */
    public function handle(Student $student, string $amount, string $callbackUrl, ?Guardian $payer = null, ?User $initiatedBy = null): array
    {
        return $this->forChildren([[$student, $amount]], $callbackUrl, $payer, $initiatedBy);
    }

    /**
     * @param  list<array{0: Student, 1: string}>  $children  each child with the amount for them
     * @return array{transaction: PaystackTransaction, authorization_url: string}
     */
    public function forChildren(array $children, string $callbackUrl, ?Guardian $payer = null, ?User $initiatedBy = null): array
    {
        $school = $this->currentSchool->require();
        if ($school->paystack_subaccount_code === null) {
            throw ValidationException::withMessages(['amount' => 'This school cannot take online payments yet. Orange Tree sets it up in the console.']);
        }
        if ($children === []) {
            throw ValidationException::withMessages(['amount' => 'Choose a child to pay for.']);
        }

        $lines = [];
        foreach ($children as $i => [$student, $amount]) {
            $lines[] = [$student, FeeRules::amount($amount, count($children) === 1 ? 'amount' : "lines.{$i}.amount")];
        }
        $amount = array_reduce($lines, fn (Money $sum, array $line) => $sum->plus($line[1]), Money::zero());
        $total = PaystackCharge::payer() === PaystackCharge::PARENT ? PaystackCharge::grossUp($amount, PaystackCharge::basisPoints()) : $amount;
        $first = $lines[0][0];

        $transaction = DB::transaction(function () use ($school, $lines, $amount, $total, $first, $payer, $initiatedBy): PaystackTransaction {
            $transaction = new PaystackTransaction([
                // The child, for a payment for one child; the lines say who, for several.
                'student_id' => count($lines) === 1 ? $first->id : null,
                'reference' => "OT{$school->id}-".Str::ulid(),
                'amount' => $amount,
                'charge' => $total->minus($amount),
                'total' => $total,
                'email' => $this->email($first, $payer),
                'initiated_by' => $initiatedBy?->id,
            ]);
            $transaction->save();
            foreach ($lines as [$student, $share]) {
                $transaction->lines()->create(['student_id' => $student->id, 'amount' => $share]);
            }

            return $transaction;
        });

        try {
            $page = $this->paystack->initialize($transaction->email, $total->pesewas, $transaction->reference,
                $school->paystack_subaccount_code, $callbackUrl, [
                    'school_id' => $school->id,
                    'transaction_id' => $transaction->id,
                    'student_id' => count($lines) === 1 ? $first->id : null,
                    'student' => implode(', ', array_map(fn (array $line) => $line[0]->full_name, $lines)),
                    'admission_number' => implode(', ', array_map(fn (array $line) => $line[0]->admission_number, $lines)),
                ]);
        } catch (PaystackException $e) {
            $transaction->forceFill(['status' => PaystackTransactionStatus::Failed, 'attention' => mb_substr($e->getMessage(), 0, 255)])->save();

            throw ValidationException::withMessages(['amount' => 'Paystack: '.$e->getMessage()]);
        }

        return ['transaction' => $transaction, 'authorization_url' => $page['authorization_url']];
    }

    /**
     * The application fee for an online application (Sprint 11): one transaction pointing at the
     * application, with no lines, so settling it never touches a student's fee account. The
     * charge, when the school passes it on, is added the same way.
     *
     * @return array{transaction: PaystackTransaction, authorization_url: string}
     */
    public function forApplication(AdmissionApplication $application, string $callbackUrl): array
    {
        $school = $this->currentSchool->require();
        if ($school->paystack_subaccount_code === null) {
            throw ValidationException::withMessages(['fee' => 'This school cannot take online payments yet. Please pay at the school office.']);
        }

        $amount = $application->fee;
        $total = PaystackCharge::payer() === PaystackCharge::PARENT ? PaystackCharge::grossUp($amount, PaystackCharge::basisPoints()) : $amount;
        $email = $application->email !== null && filter_var($application->email, FILTER_VALIDATE_EMAIL)
            ? $application->email
            : ltrim($application->phone, '+')."@{$school->subdomain}.".config('app.base_domain');

        $transaction = new PaystackTransaction([
            'reference' => "OT{$school->id}-".Str::ulid(),
            'amount' => $amount,
            'charge' => $total->minus($amount),
            'total' => $total,
            'email' => $email,
        ]);
        $transaction->forceFill(['admission_application_id' => $application->id])->save();

        try {
            $page = $this->paystack->initialize($email, $total->pesewas, $transaction->reference, $school->paystack_subaccount_code, $callbackUrl, [
                'school_id' => $school->id,
                'transaction_id' => $transaction->id,
                'application' => $application->reference,
                'student' => $application->child_name,
            ]);
        } catch (PaystackException $e) {
            $transaction->forceFill(['status' => PaystackTransactionStatus::Failed, 'attention' => mb_substr($e->getMessage(), 0, 255)])->save();

            throw ValidationException::withMessages(['fee' => 'Paystack: '.$e->getMessage()]);
        }

        return ['transaction' => $transaction, 'authorization_url' => $page['authorization_url']];
    }

    /**
     * Paystack needs an email; parents sign in with a phone. The payer's (or primary guardian's)
     * email if we have it, else an address made from their phone on the school's domain.
     */
    private function email(Student $student, ?Guardian $payer): string
    {
        $payer ??= GuardianStudent::with('guardian')->where('student_id', $student->id)->where('is_primary', true)->first()?->guardian;
        if ($payer?->email !== null && filter_var($payer->email, FILTER_VALIDATE_EMAIL)) {
            return $payer->email;
        }

        $school = $this->currentSchool->require();
        $local = $payer !== null ? ltrim($payer->phone, '+') : "student{$student->id}";

        return "{$local}@{$school->subdomain}.".config('app.base_domain');
    }
}
