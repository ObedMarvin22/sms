<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\SaveStaffFile;
use App\Actions\Payroll\PayDetails;
use App\Enums\RoleKey;
use App\Livewire\Payroll\PayDetailsPage;
use App\Livewire\Staff\File;
use App\Models\PayItem;
use App\Models\PayrollRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 15 (payroll) step 2: pay details. Now is 2 December 2026.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->travelTo('2026-12-02 09:00:00');
    $this->onSchool($this->school);
    $this->bursar = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->bursar->assignRole(RoleKey::Bursar->value); // payroll.manage
    $this->proprietor = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->proprietor->assignRole(RoleKey::Proprietor->value); // payroll.manage and approve
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value); // neither
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    $this->pay = app(PayDetails::class);
});

function payNow($staff): array
{
    return PayDetails::for($staff, CarbonImmutable::parse('2026-12-01'));
}

it('sets a basic salary, and a raise keeps what was paid before', function () {
    $this->pay->setBasic($this->bursar, $this->mrsAsante, '3,000', '2026-12');
    $this->pay->setBasic($this->bursar, $this->mrsAsante, '3,300', '2027-01');

    expect(payNow($this->mrsAsante)['basic'])->toBe(300000)
        ->and(PayDetails::for($this->mrsAsante, CarbonImmutable::parse('2027-02-01'))['basic'])->toBe(330000)
        ->and(PayItem::where('kind', 'basic')->orderBy('id')->first()->ends_on->toDateString())->toBe('2026-12-31')
        ->and(fn () => $this->pay->setBasic($this->bursar, $this->mrsAsante, '3,100', '2026-12'))->toThrow(ValidationException::class, 'already a basic salary')
        ->and(Activity::where(['log_name' => 'payroll', 'subject_type' => PayItem::class])->count())->toBeGreaterThanOrEqual(3);
});

it('adds allowances and deductions, and estimates the take-home', function () {
    $this->pay->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-12');
    $this->pay->addItem($this->bursar, $this->mrsAsante, 'allowance', 'Responsibility allowance', '500', true, '2026-12');
    $this->pay->addItem($this->bursar, $this->mrsAsante, 'allowance', 'Transport', '200', false, '2026-12');
    $this->pay->addItem($this->bursar, $this->mrsAsante, 'deduction', 'Welfare dues', '50', false, '2026-12');

    $e = payNow($this->mrsAsante)['estimate'];
    // Taxable 3,500 less SSNIT 165 = 3,335 chargeable: 4 + 10 + 2,567 × 17.5% = 463.225.
    expect($e)->toBe(['gross' => 370000, 'ssnit' => 16500, 'paye' => 46323, 'deductions' => 5000, 'net' => 370000 - 16500 - 46323 - 5000]);
});

it('repays a loan a month at a time, never more than what is left', function () {
    $this->pay->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-12');
    $loan = $this->pay->addLoan($this->bursar, $this->mrsAsante, 'Salary advance', '1,000', '400', '2026-12');

    expect(payNow($this->mrsAsante)['loans'][0])->toMatchArray(['repaid' => 0, 'due' => 40000])
        ->and(fn () => $this->pay->addLoan($this->bursar, $this->mrsAsante, 'Advance', '100', '400', '2026-12'))->toThrow(ValidationException::class, 'cannot be more than the loan');

    $this->pay->stopLoan($this->bursar, $loan);
    expect(payNow($this->mrsAsante)['loans'])->toBe([])->and(Activity::where('event', 'loan_stopped')->count())->toBe(1);
});

it('never changes an approved month', function () {
    $run = PayrollRun::create(['month' => '2026-11-01']);
    $run->forceFill(['status' => 'approved'])->save();

    expect(fn () => $this->pay->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-11'))->toThrow(ValidationException::class, 'approved up to November 2026')
        ->and($this->pay->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-12')->starts_on->toDateString())->toBe('2026-12-01');

    $item = $this->pay->addItem($this->bursar, $this->mrsAsante, 'allowance', 'Transport', '200', false, '2026-12');
    expect(fn () => $this->pay->endItem($this->bursar, $item, '2026-10'))->toThrow(ValidationException::class);
});

it('lets only payroll staff change pay, and shows pay only to them and the person', function () {
    expect(fn () => $this->pay->setBasic($this->head, $this->mrsAsante, '3000', '2026-12'))->toThrow(AuthorizationException::class)
        ->and(PayDetails::canSee($this->head, $this->mrsAsante))->toBeFalse()
        ->and(PayDetails::canSee(userOf($this->mrsAsante), $this->mrsAsante))->toBeTrue()
        ->and(PayDetails::canSee(userOf($this->mrAddo), $this->mrsAsante))->toBeFalse()
        ->and(PayDetails::canSee($this->proprietor, $this->mrsAsante))->toBeTrue();

    $this->actingAs($this->head)->get('http://greenhill.localhost/payroll/pay')->assertForbidden();
    $this->actingAs($this->bursar)->get('http://greenhill.localhost/payroll/pay')->assertOk();
});

describe('the screens', function () {
    it('lists everyone with their pay, and changes a person\'s pay', function () {
        Livewire::actingAs($this->bursar)->test(PayDetailsPage::class)
            ->assertSee('Abena Asante')->assertSee('Not set')
            ->call('open', $this->mrsAsante->id)->set('basic.amount', '3000')->call('saveBasic')->assertHasNoErrors()
            ->set('item.label', 'Responsibility allowance')->set('item.amount', '500')->call('addItem')->assertHasNoErrors()
            ->assertSee('GH₵3,000.00')->assertSee('Responsibility allowance');
    });

    it('shows a person their own pay on their staff file, and HR staff without payroll nothing', function () {
        $this->pay->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-12');
        $hr = User::factory()->for($this->school)->withTwoFactor()->create();
        $hr->assignRole(RoleKey::Administrator->value);
        app(SaveStaffFile::class)->handle($hr, $this->mrsAsante, 'employment', ['kind' => 'permanent']);

        Livewire::actingAs(userOf($this->mrsAsante))->test(File::class)->assertSee('Pay this month')->assertSee('GH₵3,000.00');
        Livewire::actingAs($hr)->test(File::class, ['staff' => $this->mrsAsante->id])->assertDontSee('Pay this month');
    });
});
