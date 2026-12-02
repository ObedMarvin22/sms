<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Payroll\PayDetails;
use App\Actions\Payroll\PayrollFiles;
use App\Actions\Payroll\RunPayroll;
use App\Actions\Payroll\SendPayrollDeadlines;
use App\Enums\RoleKey;
use App\Livewire\Payroll\RunShow;
use App\Models\User;
use App\Notifications\PayrollDeadline;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 15 (payroll) step 5: payment lists, SSNIT and GRA files, and deadlines. November's
| payroll: SSNIT by Mon 14 Dec, PAYE by Tue 15 Dec.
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
    $this->mrsAsante->forceFill(['employed_on' => '2025-09-01', 'pay_method' => 'bank', 'bank_name' => 'GCB Bank', 'bank_branch' => 'Adenta',
        'bank_account' => '1021304050607', 'ssnit_number' => 'C123456789012', 'ghana_card' => 'GHA-123456789-0'])->save();
    $this->mrAddo->forceFill(['employed_on' => '2025-09-01', 'kind' => 'national_service', 'pay_method' => 'momo', 'momo_number' => '+233244123456'])->save();
    app(PayDetails::class)->setBasic($this->bursar, $this->mrsAsante, '3000', '2026-11');
    app(PayDetails::class)->setBasic($this->bursar, $this->mrAddo, '700', '2026-11');
    $this->run = app(RunPayroll::class)->start($this->bursar, '2026-11');
});

function approveFilesRun(): void
{
    $t = test();
    app(RunPayroll::class)->submit($t->bursar, $t->run);
    app(RunPayroll::class)->approve($t->proprietor, $t->run->fresh());
    $t->run = $t->run->fresh();
}

it('is ready only once the month is approved', function () {
    expect(fn () => app(PayrollFiles::class)->table($this->run, 'payments'))->toThrow(ValidationException::class, 'once the month is approved');
});

it('lists payments by bank and mobile money, with full account numbers and the take-home', function () {
    approveFilesRun();
    $sections = app(PayrollFiles::class)->table($this->run, 'payments')->sections();

    // Abena: 3,000 − 165 SSNIT − 375.73 PAYE = 2,459.27. Kojo: 700 − 7.20 PAYE = 692.80.
    expect($sections[0]['rows'])->toBe([['Abena Asante', 'GCB Bank', 'Adenta', '1021304050607', '2459.27']])
        ->and($sections[1]['rows'])->toBe([['Kojo Addo', '+233244123456', '692.80']])
        ->and($sections[2]['rows'])->toBe([]);
});

it('gives the SSNIT schedule with tiers adding up, leaving out those who pay none', function () {
    approveFilesRun();
    $s = app(PayrollFiles::class)->table($this->run, 'ssnit')->sections()[0];

    expect($s['rows'])->toBe([['Abena Asante', 'C123456789012', 'GHA-123456789-0', '3000.00', '165.00', '390.00', '555.00', '405.00', '150.00']])
        ->and($s['totals'])->toBe(['Total', '', '', '3000.00', '165.00', '390.00', '555.00', '405.00', '150.00']);
});

it('gives the GRA PAYE return for everyone, with the TIN', function () {
    approveFilesRun();
    $p = app(PayrollFiles::class)->table($this->run, 'paye')->sections()[0];

    expect($p['rows'][0])->toBe(['Abena Asante', 'GHA-123456789-0', '3000.00', '0.00', '0.00', '3000.00', '165.00', '2835.00', '375.73'])
        ->and($p['totals'][8])->toBe('382.93'); // 375.73 + 7.20
});

it('downloads the files for payroll staff only', function () {
    approveFilesRun();
    $this->actingAs($this->bursar)->get("http://greenhill.localhost/payroll/{$this->run->id}/files/ssnit")->assertOk()->assertDownload();
    $this->actingAs(userOf($this->mrsAsante))->get("http://greenhill.localhost/payroll/{$this->run->id}/files/payments")->assertForbidden();
});

describe('deadlines', function () {
    it('reminds payroll staff three days before, on the day and the day after, until marked paid', function () {
        approveFilesRun();

        $this->travelTo('2026-12-10 08:00:00');
        expect(app(SendPayrollDeadlines::class)->handle())->toBe(0);
        $this->travelTo('2026-12-11 08:00:00'); // SSNIT in 3 days
        expect(app(SendPayrollDeadlines::class)->handle())->toBe(1);
        Notification::assertSentTo($this->bursar, PayrollDeadline::class, fn ($n) => str_contains($n->due[0], 'SSNIT for November 2026 (GH₵555.00) is due by Mon 14 Dec'));
        Notification::assertNotSentTo(userOf($this->mrsAsante), PayrollDeadline::class);

        app(PayrollFiles::class)->markFiled($this->bursar, $this->run, 'ssnit', '2026-12-11');
        $this->travelTo('2026-12-12 08:00:00'); // PAYE in 3 days; SSNIT paid
        expect(app(SendPayrollDeadlines::class)->handle())->toBe(1)
            ->and(Activity::where('event', 'ssnit_paid')->count())->toBe(1);
    });

    it('shows the files and deadlines on the approved month', function () {
        approveFilesRun();

        Livewire::actingAs($this->bursar)->test(RunShow::class, ['run' => $this->run->id])
            ->assertSee('SSNIT Tier 1 schedule')->assertSee('GRA PAYE return')->assertSee('Due by Mon 14 Dec')
            ->call('markFiled', 'paye')->assertHasNoErrors()->assertSee('Paid over 2 Dec 2026');
    });
});
