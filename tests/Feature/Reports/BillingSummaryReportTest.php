<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Fees\SaveDiscount;
use App\Actions\Fees\SetStudentDiscount;
use App\Actions\Reports\BillingSummaryReport;
use App\Enums\RoleKey;
use App\Livewire\Reports\Billing;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 9 step 3: the term billing summary. Billed against paid per class, per fee item, and
| the discounts given; the totals agree with the bills and the ledger.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool(); // Greenhill, first term
    $this->onSchool($this->school);
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
});

it('totals billed, paid and owed per class, with the collection rate', function () {
    reportBill($this->ama);
    reportBill($this->kofi);
    reportPay($this->bursar, $this->ama, '1100.00');
    reportPay($this->bursar, $this->kofi, '550.00');

    $r = app(BillingSummaryReport::class)->handle($this->term1);

    expect($r['classes'])->toHaveCount(1)
        ->and($r['classes'][0]['class'])->toBe('Primary 1')
        ->and($r['classes'][0]['students'])->toBe(2)
        ->and($r['totals']['net']->pesewas)->toBe(220000)
        ->and($r['totals']['paid']->pesewas)->toBe(165000)
        ->and($r['totals']['owing']->pesewas)->toBe(55000)
        ->and($r['totals']['rate'])->toBe(75.0)
        ->and(collect($r['items'])->map(fn ($i) => [$i['name'], $i['amount']->pesewas])->all())->toBe([['PTA dues', 20000], ['Tuition', 200000]]);
});

it('does not count an overpayment twice, and shows discounts given', function () {
    $discount = app(SaveDiscount::class)->handle(null, ['name' => 'Staff child', 'kind' => 'staff_child', 'type' => 'percent', 'value' => '50', 'whole_bill' => true]);
    app(SetStudentDiscount::class)->handle($this->kofi, $discount, true);
    reportBill($this->ama);
    reportBill($this->kofi);
    reportPay($this->bursar, $this->ama, '1500.00'); // GH₵400 in credit

    $r = app(BillingSummaryReport::class)->handle($this->term1);

    expect($r['totals']['gross']->pesewas)->toBe(220000)
        ->and($r['totals']['reductions']->pesewas)->toBe(55000)
        ->and($r['totals']['net']->pesewas)->toBe(165000)
        ->and($r['totals']['paid']->pesewas)->toBe(110000)   // Ama's whole bill; the credit is not counted
        ->and($r['totals']['owing']->pesewas)->toBe(55000)
        ->and($r['reductions'][0])->toMatchArray(['kind' => 'Discount', 'students' => 1]);
});

it('shows on screen for the current term and exports', function () {
    reportBill($this->ama);
    $this->actingAs($this->bursar);

    Livewire::test(Billing::class)
        ->assertSet('termId', (string) $this->term1->id)
        ->assertSee('Primary 1')
        ->assertSee('GH₵1,100.00');

    $this->get("http://greenhill.localhost/reports/billing/export?format=xlsx&term={$this->term1->id}")->assertOk()->assertDownload();
    $this->get("http://greenhill.localhost/reports/billing/export?format=pdf&term={$this->term1->id}")->assertOk();
});
