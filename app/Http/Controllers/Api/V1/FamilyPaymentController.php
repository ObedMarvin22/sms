<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ParentApp\StartParentPayment;
use App\Http\Resources\V1\MoneyData;
use App\Models\PaystackTransactionLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One online payment for several children (Parent app 2): {lines: [{student_id, amount}, ...]}.
 * The app opens authorization_url; once Paystack confirms, each child gets their own receipt.
 */
class FamilyPaymentController extends ParentController
{
    public function __invoke(Request $request, StartParentPayment $start): JsonResponse
    {
        $request->validate(['lines' => ['required', 'array'], 'lines.*' => ['array']]);
        /** @var list<array{student_id?: mixed, amount?: mixed}> $lines */
        $lines = array_values((array) $request->input('lines'));

        $result = $start->forChildren($this->guardian($request), $lines);
        $transaction = $result['transaction'];
        $transaction->load('lines.student');

        return response()->json(['data' => [
            'reference' => $transaction->reference,
            'authorization_url' => $result['authorization_url'],
            'lines' => $transaction->lines->map(fn (PaystackTransactionLine $line) => [
                'student_id' => $line->student_id,
                'name' => $line->student->first_name,
                'amount' => MoneyData::of($line->amount),
            ])->values(),
            'amount' => MoneyData::of($transaction->amount),
            'charge' => MoneyData::of($transaction->charge),
            'total' => MoneyData::of($transaction->total),
        ]], 201);
    }
}
