<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\RequestLeave;
use App\Actions\Hr\SaveLeaveType;
use App\Actions\Payroll\PayDetails;
use App\Actions\Payroll\PayrollLedger;
use App\Actions\Payroll\RunPayroll;
use App\Enums\PayrollStatus;
use App\Enums\RoleKey;
use App\Livewire\Payroll\Runs;
use App\Livewire\Payroll\RunShow;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\StaffLoan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 15 (payroll) step 3: the monthly run. Now is 2 December 2026; November has 30 days.
*/

beforeEach(function () {
    Notification::fake();
    $this->school = setUpChatSchool();
    $this->travelTo('2026-12-02 09:00:00');
    $this->onSchool($this->school);
    $this->bursar = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->bursar->assignRole(RoleKey::Bursar->value);
    $this->proprietor = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->proprietor->assignRole(RoleKey::Proprietor->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: chatStream('Primary 6'));
    foreach ([$this->mrsAsante, $this->mrAddo, $this->mrOwusu] as $s) {
        $s->forceFill(['employed_on' => '2025-09-01'])->save();
    }
    $this->mrAddo->forceFill(['kind' => 'national_service'])->save();

    $pay = app(PayDetails::class);
    $pay->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-11');
    $pay->addItem($this->bursar, $this->mrsAsante, 'allowance', 'Responsibility allowance', '500', true, '2026-11');
    $pay->addItem($this->bursar, $this->mrsAsante, 'allowance', 'Transport', '200', false, '2026-11');
    $pay->addItem($this->bursar, $this->mrsAsante, 'deduction', 'Welfare dues', '50', false, '2026-11');
    $this->loan = $pay->addLoan($this->bursar, $this->mrsAsante, 'Salary advance', '1,000', '400', '2026-11');
    $pay->setBasic($this->bursar, $this->mrAddo, '700', '2026-11'); // national service: no SSNIT
    // Kofi Owusu has no basic salary yet.
    $this->run = fn (string $month = '2026-11') => app(RunPayroll::class)->start($this->bursar, $month);
});

function slipOf(PayrollRun $run, $staff): Payslip
{
    return Payslip::with('lines')->where(['payroll_run_id' => $run->id, 'staff_id' => $staff->id])->sole();
}

describe('working out a month', function () {
    it('works out each payslip to the pesewa', function () {
        $run = ($this->run)();
        $a = slipOf($run, $this->mrsAsante);

        // Taxable 3,500 (basic + responsibility); SSNIT 165; chargeable 3,335; PAYE 463.23.
        expect($a->only(['basic', 'gross', 'taxable', 'ssnit_employee', 'ssnit_employer', 'ssnit_tier1', 'ssnit_tier2', 'chargeable', 'paye', 'deductions', 'net']))->toBe([
            'basic' => 300000, 'gross' => 370000, 'taxable' => 350000, 'ssnit_employee' => 16500, 'ssnit_employer' => 39000,
            'ssnit_tier1' => 40500, 'ssnit_tier2' => 15000, 'chargeable' => 333500, 'paye' => 46323, 'deductions' => 45000,
            'net' => 370000 - 16500 - 46323 - 45000,
        ])->and($a->lines->pluck('label')->all())->toBe(['Basic salary', 'Responsibility allowance', 'Transport', 'Welfare dues', 'Salary advance'])
            ->and($a->snapshot['name'])->toBe('Abena Asante');

        $b = slipOf($run, $this->mrAddo);
        expect($b->ssnit_employee)->toBe(0)->and($b->paye)->toBe(720)->and($b->net)->toBe(70000 - 720) // 4 + 32 × 10%
            ->and(Payslip::where('staff_id', $this->mrOwusu->id)->exists())->toBeFalse();
    });

    it('pays joiners, leavers and unpaid leave for the days worked', function () {
        $this->mrAddo->forceFill(['employed_on' => '2026-11-16'])->save(); // 15 of 30 days
        app(PayDetails::class)->setBasic($this->bursar, $this->mrOwusu, '3000', '2026-11');
        $this->mrOwusu->forceFill(['status' => 'left', 'left_on' => '2026-11-10'])->save(); // 10 of 30 days
        $hr = User::factory()->for($this->school)->withTwoFactor()->create();
        $hr->assignRole(RoleKey::Administrator->value);
        app(SaveLeaveType::class)->setUpDefaults($hr);
        $study = LeaveType::where('name', 'Study leave')->sole(); // unpaid
        $leave = app(RequestLeave::class)->ask($hr, $this->mrsAsante, $study->id, '2026-11-23', '2026-11-27');
        app(RequestLeave::class)->decide($this->proprietor, $leave, true);

        $run = ($this->run)();

        expect(slipOf($run, $this->mrAddo)->only(['days_paid', 'basic']))->toBe(['days_paid' => 15, 'basic' => 35000])
            ->and(slipOf($run, $this->mrOwusu)->only(['days_paid', 'basic']))->toBe(['days_paid' => 10, 'basic' => 100000])
            ->and(slipOf($run, $this->mrsAsante)->only(['days_paid', 'basic']))->toBe(['days_paid' => 25, 'basic' => 250000])
            ->and(slipOf($run, $this->mrsAsante)->lines->first()->label)->toBe('Basic salary (25 of 30 days)');
    });

    it('adds and removes one-off lines on a draft, working it out again', function () {
        $run = ($this->run)();
        $bonus = app(RunPayroll::class)->addOneOff($this->bursar, $run, $this->mrsAsante, 'pay', 'Christmas bonus', '1000', true);

        $a = slipOf($run, $this->mrsAsante);
        expect($a->gross)->toBe(470000)->and($a->paye)->toBe(68825) // chargeable 4,335 crosses into 25%: 521.50 + 667 × 25%
            ->and($a->lines->pluck('label'))->toContain('Christmas bonus');

        app(RunPayroll::class)->removeOneOff($this->bursar, $run, $bonus);
        expect(slipOf($run, $this->mrsAsante)->gross)->toBe(370000);
    });

    it('starts months in order, never in the future, never twice, and only with rates', function () {
        expect(fn () => ($this->run)('2027-01'))->toThrow(ValidationException::class, 'starts in that month')
            ->and(fn () => ($this->run)('2026-08'))->toThrow(ValidationException::class, 'no tax rates');

        ($this->run)('2026-11');
        expect(fn () => ($this->run)('2026-11'))->toThrow(ValidationException::class, 'already started')
            ->and(fn () => ($this->run)('2026-12'))->toThrow(ValidationException::class, 'Approve November 2026 first');
    });
});

describe('approving', function () {
    it('goes from draft to submitted, approved and paid, each logged', function () {
        $run = ($this->run)();
        app(RunPayroll::class)->submit($this->bursar, $run);
        app(RunPayroll::class)->approve($this->proprietor, $run->fresh());
        app(RunPayroll::class)->markPaid($this->bursar, $run->fresh(), '2026-11-28');

        expect($run->fresh()->status)->toBe(PayrollStatus::Paid)
            ->and(Activity::where('log_name', 'payroll')->where('subject_type', PayrollRun::class)->pluck('event')->all())->toBe(['started', 'submitted', 'approved', 'paid'])
            ->and(Activity::where('event', 'approved')->sole()->properties['people'])->toBe(2);
    });

    it('never lets someone approve what they submitted, and lets the approver send it back', function () {
        $run = ($this->run)();
        app(RunPayroll::class)->submit($this->proprietor, $run);
        expect(fn () => app(RunPayroll::class)->approve($this->proprietor, $run->fresh()))->toThrow(AuthorizationException::class, 'Someone else')
            ->and(fn () => app(RunPayroll::class)->approve($this->bursar, $run->fresh()))->toThrow(AuthorizationException::class);

        $run = PayrollRun::sole();
        $run->forceFill(['submitted_by' => $this->bursar->id])->save();
        app(RunPayroll::class)->sendBack($this->proprietor, $run, 'Kofi Owusu\'s salary is missing');
        expect($run->fresh()->status)->toBe(PayrollStatus::Draft);
    });

    it('refuses to submit a payslip that takes home less than nothing', function () {
        app(PayDetails::class)->addItem($this->bursar, $this->mrAddo, 'deduction', 'Rent', '1000', false, '2026-11');

        expect(fn () => app(RunPayroll::class)->submit($this->bursar, ($this->run)()))->toThrow(ValidationException::class, 'Kojo Addo would take home less than nothing');
    });

    it('never changes an approved month, and repays loans from it', function () {
        $run = ($this->run)();
        app(RunPayroll::class)->submit($this->bursar, $run);
        app(RunPayroll::class)->approve($this->proprietor, $run->fresh());
        $before = slipOf($run, $this->mrsAsante)->toArray();

        expect(fn () => app(RunPayroll::class)->compute($run->fresh()))->toThrow(ValidationException::class, 'cannot change')
            ->and(fn () => app(RunPayroll::class)->addOneOff($this->bursar, $run->fresh(), $this->mrsAsante, 'pay', 'Late bonus', '100', true))->toThrow(ValidationException::class)
            ->and(fn () => app(PayDetails::class)->setBasic($this->bursar, $this->mrsAsante, '5000', '2026-11'))->toThrow(ValidationException::class, 'approved up to November 2026')
            ->and(slipOf($run, $this->mrsAsante)->toArray())->toBe($before)
            ->and(PayrollLedger::repaid(StaffLoan::sole()))->toBe(40000);

        // December repays the next GH₵400; the last month only what is left (GH₵200).
        $dec = ($this->run)('2026-12');
        expect(slipOf($dec, $this->mrsAsante)->lines->firstWhere('label', 'Salary advance')->amount)->toBe(40000);
    });
});

describe('the screens', function () {
    it('starts a month and shows its payslips and totals', function () {
        Livewire::actingAs($this->bursar)->test(Runs::class)->set('month', '2026-11')->call('start')->assertRedirect();

        Livewire::actingAs($this->bursar)->test(RunShow::class, ['run' => PayrollRun::sole()->id])
            ->assertSee('Payroll for November 2026')->assertSee('Abena Asante')->assertSee('Submit for approval')
            ->call('recompute')->assertSee('Kofi Owusu: no basic salary')
            ->call('submit')->assertSee('Waiting for approval');

        Livewire::actingAs($this->proprietor)->test(RunShow::class, ['run' => PayrollRun::sole()->id])
            ->call('approve')->assertHasNoErrors()->assertSee('locked');
    });

    it('keeps the payroll from staff without payroll permissions', function () {
        $head = User::factory()->for($this->school)->withTwoFactor()->create();
        $head->assignRole(RoleKey::Headteacher->value);
        $run = ($this->run)();

        $this->actingAs($head)->get('http://greenhill.localhost/payroll')->assertForbidden();
        $this->actingAs($head)->get("http://greenhill.localhost/payroll/{$run->id}")->assertForbidden();
        $this->actingAs(userOf($this->mrsAsante))->get("http://greenhill.localhost/payroll/{$run->id}")->assertForbidden();
    });
});
