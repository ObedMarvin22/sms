<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Payroll\CorrectPayslip;
use App\Actions\Payroll\PayDetails;
use App\Actions\Payroll\PayrollFigures;
use App\Actions\Payroll\RunPayroll;
use App\Enums\RoleKey;
use App\Livewire\Payroll\Runs;
use App\Livewire\Payroll\RunShow;
use App\Models\PayrollAdjustment;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 15 (payroll) step 6: corrections and payroll at a glance. October and November are
| approved; December is the next open month. Now is 2 December 2026.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->travelTo('2026-10-28 09:00:00');
    $this->onSchool($this->school);
    $this->bursar = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->bursar->assignRole(RoleKey::Bursar->value);
    $this->proprietor = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->proprietor->assignRole(RoleKey::Proprietor->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrsAsante->forceFill(['employed_on' => '2025-09-01', 'department' => 'Upper Primary'])->save();
    app(PayDetails::class)->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-10');
    foreach (['2026-10' => '2026-10-28 09:00:00', '2026-11' => '2026-11-27 09:00:00'] as $month => $now) {
        $this->travelTo($now);
        $run = app(RunPayroll::class)->start($this->bursar, $month);
        app(RunPayroll::class)->submit($this->bursar, $run);
        app(RunPayroll::class)->approve($this->proprietor, $run->fresh());
    }
    $this->travelTo('2026-12-02 09:00:00');
    $this->october = Payslip::whereHas('run', fn ($q) => $q->whereDate('month', '2026-10-01'))->sole();
});

it('puts a correction into the next open month, with its reason, logged, and never changes the approved one', function () {
    $before = $this->october->fresh()->toArray();
    $c = app(CorrectPayslip::class)->handle($this->bursar, $this->october->load('run'), 'pay', 'Responsibility allowance', '500', true, 'Allowance missed in October');

    expect($c->month->toDateString())->toBe('2026-12-01')->and($c->label)->toBe('Correction for October 2026: Responsibility allowance')
        ->and($this->october->fresh()->toArray())->toBe($before)
        ->and(Activity::where('event', 'corrected')->sole()->properties['reason'])->toBe('Allowance missed in October');

    $dec = app(RunPayroll::class)->start($this->bursar, '2026-12');
    $slip = Payslip::with('lines')->where('payroll_run_id', $dec->id)->sole();
    expect($slip->gross)->toBe(350000)->and($slip->lines->pluck('label'))->toContain('Correction for October 2026: Responsibility allowance');
});

it('takes an overpayment back, and can be withdrawn only while the month is a draft', function () {
    $c = app(CorrectPayslip::class)->handle($this->bursar, $this->october->load('run'), 'deduction', 'Transport paid twice', '200', false, 'Paid twice in October');
    $dec = app(RunPayroll::class)->start($this->bursar, '2026-12');
    expect(Payslip::where('payroll_run_id', $dec->id)->sole()->deductions)->toBe(20000);

    expect(fn () => app(RunPayroll::class)->removeOneOff($this->bursar, $dec, $c))->toThrow(ValidationException::class, 'removed from Corrections');
    app(CorrectPayslip::class)->withdraw($this->bursar, $c);
    expect(Payslip::where('payroll_run_id', $dec->id)->sole()->deductions)->toBe(0);

    $again = app(CorrectPayslip::class)->handle($this->bursar, $this->october->load('run'), 'deduction', 'Transport paid twice', '200', false, 'Paid twice in October');
    app(RunPayroll::class)->submit($this->bursar, $dec->fresh());
    expect(fn () => app(CorrectPayslip::class)->withdraw($this->bursar, $again))->toThrow(ValidationException::class, 'not yet submitted');
});

it('needs a reason and an approved payslip', function () {
    expect(fn () => app(CorrectPayslip::class)->handle($this->bursar, $this->october->load('run'), 'pay', 'Allowance', '500', true, ''))->toThrow(ValidationException::class, 'Say what went wrong');

    $dec = app(RunPayroll::class)->start($this->bursar, '2026-12');
    $draft = Payslip::with('run')->where('payroll_run_id', $dec->id)->sole();
    expect(fn () => app(CorrectPayslip::class)->handle($this->bursar, $draft, 'pay', 'Allowance', '500', true, 'Some reason'))->toThrow(ValidationException::class, 'still a draft');
});

it('shows payroll cost by month and department', function () {
    $f = app(PayrollFigures::class);

    expect(array_column($f->months(), 'label'))->toBe(['Oct 2026', 'Nov 2026'])
        ->and($f->months()[0]['cost'])->toBe(339000) // 3,000 + 13% employer SSNIT
        ->and($f->departments())->toBe(['month' => 'November 2026', 'rows' => [['label' => 'Upper Primary', 'cost' => 339000, 'people' => 1]]]);

    Livewire::actingAs($this->bursar)->test(Runs::class)->assertSee('Cost to the school by month')->assertSee('By department, November 2026');
});

it('corrects from the approved month\'s page, and lists corrections waiting', function () {
    Livewire::actingAs($this->bursar)->test(RunShow::class, ['run' => $this->october->payroll_run_id])
        ->call('startCorrection', $this->october->id)
        ->set('correction.label', 'Responsibility allowance')->set('correction.amount', '500')->set('correction.reason', 'Missed in October')
        ->call('saveCorrection')->assertHasNoErrors();

    expect(PayrollAdjustment::sole()->corrects_payslip_id)->toBe($this->october->id);
    Livewire::actingAs($this->bursar)->test(Runs::class)->assertSee('Corrections waiting')->assertSee('Missed in October')->assertSee('December 2026');
});
