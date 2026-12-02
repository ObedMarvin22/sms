<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Payroll\PayDetails;
use App\Actions\Payroll\RunPayroll;
use App\Enums\RoleKey;
use App\Livewire\Payroll\MyPayslips;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use Livewire\Livewire;

/*
| Sprint 15 (payroll) step 4: payslips as PDF and My payslips. Now is 2 December 2026.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->travelTo('2026-12-02 09:00:00');
    $this->onSchool($this->school);
    $this->bursar = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->bursar->assignRole(RoleKey::Bursar->value);
    $this->proprietor = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->proprietor->assignRole(RoleKey::Proprietor->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    $this->mrsAsante->forceFill(['employed_on' => '2025-09-01', 'bank_name' => 'GCB Bank', 'bank_account' => '1021304050607', 'pay_method' => 'bank', 'ssnit_number' => 'C123456789012'])->save();
    $this->mrAddo->forceFill(['employed_on' => '2025-09-01'])->save();
    app(PayDetails::class)->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-11');
    app(PayDetails::class)->setBasic($this->bursar, $this->mrAddo, '2500', '2026-11');
    $this->run = app(RunPayroll::class)->start($this->bursar, '2026-11');
    $this->slip = Payslip::where(['payroll_run_id' => $this->run->id, 'staff_id' => $this->mrsAsante->id])->sole();
});

function approveRun(): void
{
    $t = test();
    app(RunPayroll::class)->submit($t->bursar, $t->run);
    app(RunPayroll::class)->approve($t->proprietor, $t->run->fresh());
}

it('shows the payslip with pay, what was taken off, take-home, and only the end of the account number', function () {
    $html = view('pdf.payslip', ['school' => $this->school, 'logo' => null, 'run' => $this->run, 'slips' => [$this->slip->load('lines')],
        'ytd' => [], 'loans' => [], 'printedAt' => now()])->render();

    expect($html)->toContain('Payslip for November 2026')->toContain('(draft, not approved)')->toContain('Abena Asante')
        ->toContain('C123456789012')->toContain('account ending 0607')->not->toContain('1021304050607')
        ->toContain('GH₵165.00')->toContain('Take-home pay')->toContain('GH₵390.00'); // employer SSNIT
});

it('lets staff download their own payslip only once the month is approved', function () {
    $url = "http://greenhill.localhost/payslips/{$this->slip->id}.pdf";
    $this->actingAs(userOf($this->mrsAsante))->get($url)->assertNotFound(); // still a draft

    approveRun(); // submitting works the draft out again, so the payslip is a new one
    $url = 'http://greenhill.localhost/payslips/'.Payslip::where('staff_id', $this->mrsAsante->id)->sole()->id.'.pdf';
    $this->actingAs(userOf($this->mrsAsante))->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(userOf($this->mrAddo))->get($url)->assertNotFound(); // someone else's
    $this->actingAs($this->bursar)->get($url)->assertOk();
});

it('prints every payslip of a month in one file for payroll staff', function () {
    $this->actingAs($this->bursar)->get("http://greenhill.localhost/payroll/{$this->run->id}/payslips.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs(userOf($this->mrsAsante))->get("http://greenhill.localhost/payroll/{$this->run->id}/payslips.pdf")->assertForbidden();
});

it('lists approved payslips in My payslips, never drafts', function () {
    Livewire::actingAs(userOf($this->mrsAsante))->test(MyPayslips::class)->assertSee('No payslips yet');

    approveRun();
    Livewire::actingAs(userOf($this->mrsAsante))->test(MyPayslips::class)->assertSee('November 2026')->assertSee('Take-home')->assertDontSee('Kojo Addo');
    expect(PayrollRun::sole()->status->locked())->toBeTrue();
});
