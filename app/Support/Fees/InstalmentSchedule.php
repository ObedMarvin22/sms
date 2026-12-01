<?php

namespace App\Support\Fees;

use App\Models\Bill;
use App\Models\BillInstalment;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * What is still unpaid of each instalment of a bill, the same way the debtors report counts it:
 * payments clear the oldest debt first, so what a family still owes is counted against this
 * term's bill (up to its total) and, within it, against the latest instalments.
 */
final class InstalmentSchedule
{
    /**
     * @param  int  $owing  the student's whole ledger balance, in pesewas
     * @return list<array{instalment: BillInstalment, unpaid: int, upToDate: int}> upToDate: what to pay now to have covered this instalment and those before it
     */
    public static function for(Bill $bill, int $owing): array
    {
        $net = max(0, $bill->net->pesewas);
        $paid = $net - min(max(0, $owing), $net);

        $rows = [];
        $cumulative = 0;
        foreach ($bill->instalments->sortBy('sequence') as $instalment) {
            $cumulative += $instalment->amount->pesewas;
            $upToDate = max(0, $cumulative - $paid);
            $rows[] = ['instalment' => $instalment, 'unpaid' => min($instalment->amount->pesewas, $upToDate), 'upToDate' => $upToDate];
        }

        return $rows;
    }

    /**
     * What the family should pay next, the same figure the due-date reminder gives:
     *
     * - instalments missed: the first missed day, and everything due by today;
     * - otherwise the next instalment not yet paid, and what covers it.
     *
     * @return array{due_on: CarbonImmutable, amount: Money, overdue: bool}|null
     */
    public static function next(Bill $bill, int $owing): ?array
    {
        $today = CarbonImmutable::today();
        $rows = array_values(array_filter(self::for($bill, $owing), fn (array $row) => $row['unpaid'] > 0));
        if ($rows === []) {
            return null;
        }

        $missed = array_values(array_filter($rows, fn (array $row) => $row['instalment']->due_on->lt($today)));
        if ($missed !== []) {
            return ['due_on' => $missed[0]['instalment']->due_on, 'amount' => Money::pesewas(end($missed)['upToDate']), 'overdue' => true];
        }

        return ['due_on' => $rows[0]['instalment']->due_on, 'amount' => Money::pesewas($rows[0]['upToDate']), 'overdue' => false];
    }
}
