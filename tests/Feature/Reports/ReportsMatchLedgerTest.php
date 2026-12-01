<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Payments\ReversePayment;
use App\Actions\Reports\BillingSummaryReport;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Enums\LedgerEntryType;
use App\Enums\RoleKey;
use App\Models\Bill;
use App\Models\LedgerEntry;
use App\Models\Student;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 9 Done-when: collections, debtors and billing totals match the ledger exactly. One
| mixed term (full, part, none, a reversal, an overpayment), each report checked against
| the ledger entries themselves rather than against the payments it was built from.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool(); // Wednesday 28 Oct 2026, first term
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
});

it('agrees with the ledger in every report', function () {
    $students = collect(['Ama', 'Kofi', 'Esi', 'Yaw', 'Abena'])->map(fn ($name) => feeStudent($name));
    $students->each(fn (Student $s) => reportBill($s));
    [$ama, $kofi, $esi, $yaw, $abena] = $students->all();

    reportPay($this->bursar, $ama, '1100.00', 'cash', '2026-10-05');           // in full
    reportPay($this->bursar, $kofi, '400.00', 'momo', '2026-10-12');           // part
    reportPay($this->bursar, $kofi, '250.50', 'cash', '2026-10-27');           // part again
    $wrong = reportPay($this->bursar, $esi, '600.00', 'bank', '2026-10-20');   // then reversed
    app(ReversePayment::class)->handle($this->bursar, $wrong, 'Wrong child.');
    reportPay($this->bursar, $abena, '1300.00', 'cash', '2026-10-28');         // overpaid
    // Yaw pays nothing.

    $from = '2026-09-01';
    $to = '2026-10-28';
    $paymentEntries = LedgerEntry::whereIn('type', [LedgerEntryType::Payment, LedgerEntryType::Reversal])
        ->whereBetween('entry_date', [$from, $to])->sum('amount');
    $balances = $students->mapWithKeys(fn (Student $s) => [$s->id => LedgerEntry::balanceFor($s->id)->pesewas]);
    $owed = $balances->filter(fn ($b) => $b > 0)->sum();
    $billEntries = LedgerEntry::where('type', LedgerEntryType::Bill)
        ->whereIn('bill_id', Bill::where('term_id', $this->term1->id)->pluck('id'))->sum('amount');

    // Collections: what came in, net of the reversal, is the ledger's payments and reversals.
    $collections = app(CollectionsReport::class)->handle($from, $to);
    expect($collections['total']->pesewas)->toBe(-(int) $paymentEntries)
        ->and($collections['total']->pesewas)->toBe(110000 + 40000 + 25050 + 130000);

    // Debtors: everyone with a balance above nil, for exactly that balance.
    $debtors = app(DebtorsReport::class)->handle();
    expect($debtors['owing']->pesewas)->toBe($owed)
        ->and($debtors['count'])->toBe($balances->filter(fn ($b) => $b > 0)->count())
        ->and(collect($debtors['rows'])->mapWithKeys(fn ($r) => [$r['student']->id => $r['owing']->pesewas])->all())
        ->toEqual($balances->filter(fn ($b) => $b > 0)->all());

    // Billing: what was billed is the ledger's bill entries; owed this term is what the ledger
    // says is owed (no earlier arrears here), and the overpayment counts no further than its bill.
    $billing = app(BillingSummaryReport::class)->handle($this->term1);
    expect($billing['totals']['net']->pesewas)->toBe((int) $billEntries)
        ->and($billing['totals']['owing']->pesewas)->toBe($owed)
        ->and($billing['totals']['paid']->pesewas)->toBe((int) $billEntries - $owed);
});
