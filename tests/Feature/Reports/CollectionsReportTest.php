<?php

require_once __DIR__.'/../Fees/helpers.php';

use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReversePayment;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Students\MoveStudent;
use App\Enums\PaymentMethod;
use App\Enums\RoleKey;
use App\Livewire\Reports\Collections;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 9 step 1: the collections report. Totals by method, day, class and recorder all come
| from the same payments, and reversed payments are left out.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool(); // Greenhill, 28 Oct 2026
    $this->onSchool($this->school);
    $this->bursar = staffWith(RoleKey::Bursar);
    $this->bursar->forceFill(['name' => 'Esi Bursar'])->save();
    $this->cashier = staffWith(RoleKey::Bursar);
    $this->cashier->forceFill(['name' => 'Kojo Cashier'])->save();
    $this->ama = feeStudent('Ama');   // Primary 1
    $this->kofi = feeStudent('Kofi');
});

function pay(User $by, Student $student, string $amount, string $method = 'cash', string $date = '2026-10-28'): Payment
{
    return app(RecordPayment::class)->handle($by, $student, ['amount' => $amount, 'method' => $method, 'paid_on' => $date,
        'reference' => $method === 'cash' ? null : 'REF'.random_int(1000, 9999)],
        $method === 'cash' ? null : UploadedFile::fake()->image('proof.jpg'));
}

it('totals payments by method, day and recorder, leaving out reversals and other dates', function () {
    pay($this->bursar, $this->ama, '200.00');
    pay($this->bursar, $this->kofi, '150.50', 'momo');
    pay($this->cashier, $this->ama, '100.00', 'cash', '2026-10-27');
    $this->travelTo('2026-09-05 09:00:00'); // payments may only be dated within the last 30 days
    pay($this->cashier, $this->kofi, '999.00', 'cash', '2026-09-01'); // before the period
    $this->travelTo('2026-10-28 09:00:00');
    $reversed = pay($this->bursar, $this->kofi, '50.00');
    app(ReversePayment::class)->handle($this->bursar, $reversed, 'Recorded twice');

    $r = app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31');

    expect($r['total']->pesewas)->toBe(45050)
        ->and($r['count'])->toBe(3)
        ->and(collect($r['byMethod'])->mapWithKeys(fn ($m) => [$m['method']->value => $m['total']->pesewas])->all())->toBe(['cash' => 30000, 'momo' => 15050])
        ->and(collect($r['byDay'])->map(fn ($d) => [$d['date']->toDateString(), $d['total']->pesewas])->all())->toBe([['2026-10-27', 10000], ['2026-10-28', 35050]])
        ->and(collect($r['byRecorder'])->map(fn ($x) => [$x['recorder'], $x['method']->value, $x['total']->pesewas])->sortBy(0)->values()->all())
        ->toBe([['Esi Bursar', 'cash', 20000], ['Esi Bursar', 'momo', 15050], ['Kojo Cashier', 'cash', 10000]])
        ->and($r['reversed'])->toMatchArray(['count' => 1])
        ->and($r['reversed']['total']->pesewas)->toBe(5000);
});

it('totals by class, and filters by method and class', function () {
    $p2 = feeStudent('Esi');
    app(MoveStudent::class)->handle($p2, $this->p2->streams()->sole(), null, '2026-10-01', 'Moved up');
    pay($this->bursar, $this->ama, '100.00');
    pay($this->bursar, $p2, '300.00', 'bank');

    $all = app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31');
    $bank = app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31', PaymentMethod::Bank->value);
    $p1 = app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31', null, $this->p1->id);

    expect(collect($all['byClass'])->map(fn ($c) => [$c['class'], $c['total']->pesewas])->all())->toBe([['Primary 1', 10000], ['Primary 2', 30000]])
        ->and($bank['total']->pesewas)->toBe(30000)
        ->and($p1['total']->pesewas)->toBe(10000);
});

it('refuses a period that ends before it starts', function () {
    app(CollectionsReport::class)->handle('2026-10-31', '2026-10-01');
})->throws(ValidationException::class);

it('exports to Excel and PDF, for finance staff only', function () {
    pay($this->bursar, $this->ama, '200.00');
    $this->actingAs($this->bursar);

    $this->get('http://greenhill.localhost/reports/collections/export?format=xlsx&from=2026-10-01&to=2026-10-31')->assertOk()->assertDownload();
    $this->get('http://greenhill.localhost/reports/collections/export?format=pdf&from=2026-10-01&to=2026-10-31')->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $teacher = User::factory()->for($this->school)->create();
    $teacher->assignRole(RoleKey::ClassTeacher->value);
    $this->actingAs($teacher)->get('http://greenhill.localhost/reports/collections/export?format=xlsx')->assertForbidden();
});

it('shows the report on screen with this term by default', function () {
    pay($this->bursar, $this->ama, '200.00');
    $this->actingAs($this->bursar);

    Livewire::test(Collections::class)
        ->assertSet('from', $this->term1->starts_on->toDateString())
        ->assertSee('GH₵200.00')
        ->assertSee('Esi Bursar')
        ->call('range', 'today')
        ->assertSet('from', '2026-10-28');
});
