<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Reports\FinanceDashboard;
use App\Enums\PaystackTransactionStatus;
use App\Enums\RoleKey;
use App\Livewire\Reports\FinanceSummary;
use App\Models\PaystackTransaction;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 9 step 5: the finance summary on the dashboard, built from the reports so the numbers
| agree with them.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool(); // Wednesday 28 Oct 2026, first term
    $this->onSchool($this->school);
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
    reportBill($this->ama);
    reportBill($this->kofi);
});

it('shows today, this term, what is owed, the collection rate and the weekly totals', function () {
    reportPay($this->bursar, $this->ama, '1100.00');
    reportPay($this->bursar, $this->kofi, '100.00', 'cash', '2026-10-20');

    $d = app(FinanceDashboard::class)->handle();

    expect($d['today']->pesewas)->toBe(110000)
        ->and($d['term']->pesewas)->toBe(120000)
        ->and($d['owing']->pesewas)->toBe(100000)
        ->and($d['debtors'])->toBe(1)
        ->and($d['rate'])->toBe(54.5)
        ->and($d['weeks'])->toHaveCount(8)
        ->and(array_sum(array_map(fn ($w) => $w['total']->pesewas, $d['weeks'])))->toBe(120000)
        ->and($d['topClasses'][0])->toMatchArray(['class' => 'Primary 1', 'students' => 1]);
});

it('counts Paystack checks waiting', function () {
    PaystackTransaction::factory()->for($this->school)->create(['student_id' => $this->ama->id, 'status' => PaystackTransactionStatus::Attention->value, 'attention' => 'Amount differs']);

    expect(app(FinanceDashboard::class)->handle()['checks'])->toBe(1);
});

it('appears on the dashboard for finance staff only', function () {
    $this->actingAs($this->bursar)->get('http://greenhill.localhost/dashboard')->assertOk()->assertSee('finance-summary');
    Livewire::withoutLazyLoading()->actingAs($this->bursar)->test(FinanceSummary::class)->assertSee('Owed to the school');

    $teacher = staffWith(RoleKey::ClassTeacher);
    $this->actingAs($teacher)->get('http://greenhill.localhost/dashboard')->assertOk()->assertDontSee('finance-summary');
});
