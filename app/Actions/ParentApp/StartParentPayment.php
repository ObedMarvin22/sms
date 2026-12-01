<?php

namespace App\Actions\ParentApp;

use App\Actions\Paystack\InitialisePaystackPayment;
use App\Models\Guardian;
use App\Models\PaystackTransaction;
use App\Models\Student;
use Illuminate\Validation\ValidationException;

/**
 * A parent starts paying fees online: a Paystack page for the amount they chose, with them as
 * the payer. Paystack sends them back to the school's /pay/return page afterwards. One payment
 * may cover several children (Parent app 2): each child gets their own receipt.
 */
class StartParentPayment
{
    public const MAX_CHILDREN = 10;

    public function __construct(private InitialisePaystackPayment $initialise, private FindParentChild $find) {}

    /**
     * @return array{transaction: PaystackTransaction, authorization_url: string}
     */
    public function handle(Guardian $guardian, Student $student, string $amount): array
    {
        return $this->initialise->handle($student, $amount, route('paystack.return'), payer: $guardian, initiatedBy: $guardian->user);
    }

    /**
     * @param  list<array{student_id?: mixed, amount?: mixed}>  $lines
     * @return array{transaction: PaystackTransaction, authorization_url: string}
     */
    public function forChildren(Guardian $guardian, array $lines): array
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Choose at least one child to pay for.']);
        }
        if (count($lines) > self::MAX_CHILDREN) {
            throw ValidationException::withMessages(['lines' => 'Pay for up to '.self::MAX_CHILDREN.' children at a time.']);
        }

        $children = [];
        $seen = [];
        foreach ($lines as $i => $line) {
            $studentId = is_numeric($line['student_id'] ?? null) ? (int) $line['student_id'] : 0;
            if (isset($seen[$studentId])) {
                throw ValidationException::withMessages(["lines.{$i}.student_id" => 'Each child once, please.']);
            }
            $seen[$studentId] = true;

            // Only children whose fees this guardian may see (full access).
            $student = $this->find->handle($guardian, $studentId, fees: true)->student;
            $children[] = [$student, is_string($line['amount'] ?? null) ? $line['amount'] : ''];
        }

        return $this->initialise->forChildren($children, route('paystack.return'), payer: $guardian, initiatedBy: $guardian->user);
    }
}
