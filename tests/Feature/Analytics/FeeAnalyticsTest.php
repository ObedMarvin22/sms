<?php

require_once __DIR__.'/../Reports/helpers.php';

use App\Actions\Analytics\FeeFigures;
use App\Actions\Fees\SaveInstalmentPlan;
use App\Actions\Fees\SetInstalmentPlan;
use App\Actions\Reports\BillingSummaryReport;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Enums\RoleKey;
use App\Livewire\Analytics\Fees;
use App\Models\LedgerEntry;
use App\Models\Term;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 13 (analytics) step 4: fees. Now is Wednesday 28 Oct 2026, first term (8 Sep – 18 Dec).
| Each Primary 1 bill is GH₵1,100.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool();
    $this->onSchool($this->school);
    $this->head = staffWith(RoleKey::Headteacher);
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
    $this->esi = feeStudent('Esi');
    foreach ([$this->ama, $this->kofi, $this->esi] as $child) {
        reportBill($child);
    }
    reportPay($this->bursar, $this->ama, '1100.00', 'momo', '2026-10-01');
    reportPay($this->bursar, $this->kofi, '400.00', 'cash', '2026-10-20');
    $this->term = Term::current()->sole();
});

function analyticsFees(?int $classId = null): array
{
    return app(FeeFigures::class)->handle(test()->term, $classId);
}

it('agrees with Term billing, Collections and Debtors to the pesewa', function () {
    $f = analyticsFees();
    $billing = app(BillingSummaryReport::class)->handle($this->term)['totals'];
    $collections = app(CollectionsReport::class)->handle('2026-09-08', '2026-10-28');
    $debtors = app(DebtorsReport::class)->handle();

    expect($f['billed'])->toBe($billing['net']->pesewas)->toBe(330000)
        ->and($f['paid'])->toBe($billing['paid']->pesewas)->toBe(150000)
        ->and($f['rate'])->toBe($billing['rate'])
        ->and($f['collected'])->toBe($collections['total']->pesewas)->toBe(150000)
        ->and($f['owing'])->toBe($debtors['owing']->pesewas)->toBe(180000)
        ->and($f['debtors'])->toBe($debtors['count'])->toBe(2)
        ->and(array_sum(array_column($f['methods'], 'total')))->toBe($f['collected'])
        ->and(array_sum(array_column($f['ages'], 'total')))->toBe($f['owing'])
        ->and(end($f['weeks'])['cumulative'])->toBe($f['collected']);
});

it('ages what is owed, oldest charges cleared first', function () {
    // Kwame: GH₵1,000 charged 1 Jul and GH₵500 on 10 Sep; GH₵1,200 paid 1 Oct; GH₵200 charged
    // 20 Oct. The payment clears July and GH₵200 of September, so GH₵300 is 31–60 days old and
    // GH₵200 is 0–30 days.
    $kwame = feeStudent('Kwame');
    foreach ([['2026-07-01', 100000], ['2026-09-10', 50000], ['2026-10-01', -120000], ['2026-10-20', 20000]] as [$day, $amount]) {
        LedgerEntry::create(['student_id' => $kwame->id, 'type' => 'adjustment', 'amount' => Money::pesewas($amount), 'description' => 'Test', 'entry_date' => $day]);
    }

    $ages = collect(app(FeeFigures::class)->ages([$kwame->id], CarbonImmutable::today()))->pluck('total', 'label');

    expect($ages->all())->toBe(['0–30 days' => 20000, '31–60 days' => 30000, '61–90 days' => 0, 'Over 90 days' => 0]);
});

it('counts families on a plan who are up to date or behind', function () {
    $plan = app(SaveInstalmentPlan::class)->handle($this->term, null, 'Halves', [
        ['due_on' => '2026-10-01', 'percent' => '50'], ['due_on' => '2026-11-30', 'percent' => '50'],
    ], false);
    $onPlan = feeStudent('Yaw');
    $behind = feeStudent('Abena');
    foreach ([$onPlan, $behind] as $child) {
        app(SetInstalmentPlan::class)->handle($child, $this->term, $plan);
        reportBill($child);
    }
    reportPay($this->bursar, $onPlan, '550.00');

    expect(analyticsFees()['plans'])->toBe(['on_track' => 1, 'behind' => 1]);
});

it('narrows to one class', function () {
    $f = analyticsFees($this->p1->id);

    expect($f['billed'])->toBe(330000)->and($f['classes'])->toHaveCount(1)->and($f['classes'][0]['class'])->toBe('Primary 1');
});

describe('the page', function () {
    it('shows the figures to heads who see finance', function () {
        Livewire::actingAs($this->head)->test(Fees::class)
            ->assertSee('Billed this term')->assertSee('GH₵3,300.00')->assertSee('Money in this term')->assertSee('GH₵1,500.00')
            ->assertSee('How families paid')->assertSee('Mobile money')->assertSee('How long it has been owed')->assertSee('By class');
    });

    it('is closed to staff without both analytics and finance', function () {
        $this->actingAs($this->head)->get('http://greenhill.localhost/analytics/fees')->assertOk();
        $this->actingAs(staffWith(RoleKey::Administrator))->get('http://greenhill.localhost/analytics/fees')->assertForbidden(); // no finance
        $this->actingAs($this->bursar)->get('http://greenhill.localhost/analytics/fees')->assertForbidden(); // no whole-school analytics
    });
});
