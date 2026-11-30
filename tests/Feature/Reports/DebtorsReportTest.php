<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Fees\SaveInstalmentPlan;
use App\Actions\Fees\SendFeeReminders;
use App\Actions\Fees\SetInstalmentPlan;
use App\Actions\Payments\AdjustBalance;
use App\Actions\Reports\DebtorsReport;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Livewire\Reports\Debtors;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\MessageCreditEntry;
use App\Models\SmsMessage;
use App\Notifications\FeeReminder;
use App\Services\Sms\SmsGateway;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Fakes\FakeSmsGateway;

/*
| Sprint 9 step 2: the debtors report. Balances from the ledger, split into this term and
| earlier terms; overdue instalments; fee reminders by SMS and in-app.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool(); // Greenhill, 28 Oct 2026; first term from September
    $this->onSchool($this->school);
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']); // GH₵1,100 a term
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
    $this->esi = feeStudent('Esi');
});

function debtorRow(array $report, $student): ?array
{
    return collect($report['rows'])->first(fn ($r) => $r['student']->is($student));
}

it('lists only those who owe, biggest first, with totals that match the ledger', function () {
    reportBill($this->ama);
    reportBill($this->kofi);
    reportBill($this->esi);
    reportPay($this->bursar, $this->kofi, '600.00');
    reportPay($this->bursar, $this->esi, '1100.00'); // paid in full

    $r = app(DebtorsReport::class)->handle();

    expect(array_map(fn ($row) => $row['student']->first_name, $r['rows']))->toBe(['Ama', 'Kofi'])
        ->and($r['owing']->pesewas)->toBe(110000 + 50000)
        ->and(debtorRow($r, $this->kofi)['this_term']->pesewas)->toBe(50000)
        ->and(debtorRow($r, $this->kofi)['earlier']->pesewas)->toBe(0);
});

it('separates arrears from earlier terms and counts them overdue', function () {
    app(AdjustBalance::class)->handle($this->bursar, $this->ama, 'charge', '300.00', 'Arrears from last year'); // before this term's bill
    reportBill($this->ama);

    $row = debtorRow(app(DebtorsReport::class)->handle(), $this->ama);

    expect($row['owing']->pesewas)->toBe(140000)
        ->and($row['this_term']->pesewas)->toBe(110000)
        ->and($row['earlier']->pesewas)->toBe(30000)
        ->and($row['overdue']->pesewas)->toBe(30000); // no plan: only the arrears are overdue
});

it('counts instalments already due and not paid as overdue', function () {
    $plan = app(SaveInstalmentPlan::class)->handle($this->term1, null, 'Halves',
        [['due_on' => '2026-09-18', 'percent' => '50'], ['due_on' => '2026-11-20', 'percent' => '50']], false);
    app(SetInstalmentPlan::class)->handle($this->ama, $this->term1, $plan);
    app(SetInstalmentPlan::class)->handle($this->kofi, $this->term1, $plan);
    reportBill($this->ama);
    reportBill($this->kofi);
    reportPay($this->bursar, $this->kofi, '550.00'); // the first half

    $r = app(DebtorsReport::class)->handle();

    expect(debtorRow($r, $this->ama)['overdue']->pesewas)->toBe(55000)  // first half due, nothing paid
        ->and(debtorRow($r, $this->kofi)['overdue']->pesewas)->toBe(0)   // first half paid; second not due yet
        ->and(array_map(fn ($row) => $row['student']->first_name, app(DebtorsReport::class)->handle(['overdue_only' => true])['rows']))->toBe(['Ama']);
});

it('filters by class and minimum, and shows the main contact', function () {
    reportBill($this->ama);
    reportBill($this->kofi);
    reportPay($this->bursar, $this->kofi, '1000.00');
    $mother = Guardian::factory()->for($this->school)->create(['name' => 'Akosua Owusu', 'phone' => '+233244000111']);
    (new GuardianStudent(['guardian_id' => $mother->id, 'student_id' => $this->ama->id, 'relationship' => 'mother', 'access_level' => 'full']))->save();

    $r = app(DebtorsReport::class)->handle(['min' => 50000]);

    expect(array_map(fn ($row) => $row['student']->first_name, $r['rows']))->toBe(['Ama'])
        ->and($r['rows'][0]['phone'])->toBe('+233244000111')
        ->and(app(DebtorsReport::class)->handle(['class_id' => $this->p2->id])['rows'])->toBe([]);
});

describe('fee reminders', function () {
    beforeEach(function () {
        $this->sms = new FakeSmsGateway;
        app()->instance(SmsGateway::class, $this->sms);
        MessageCreditEntry::factory()->for($this->school)->create(['units' => 20]);
        reportBill($this->ama);
        reportBill($this->esi);
        reportPay($this->bursar, $this->esi, '1100.00');
        $this->mother = Guardian::factory()->for($this->school)->create(['name' => 'Akosua Owusu', 'phone' => '+233244000111']);
        $link = new GuardianStudent(['guardian_id' => $this->mother->id, 'student_id' => $this->ama->id, 'relationship' => 'mother', 'access_level' => 'full']);
        $link->is_primary = true;
        $link->save();
        $this->father = Guardian::factory()->for($this->school)->create(['phone' => '+233244000222']);
        (new GuardianStudent(['guardian_id' => $this->father->id, 'student_id' => $this->ama->id, 'relationship' => 'father', 'access_level' => GuardianAccess::Full->value]))->save();
    });

    it('notifies every full-access guardian and texts the main contact once, skipping those who owe nothing', function () {
        Notification::fake();

        $done = app(SendFeeReminders::class)->handle($this->bursar, [$this->ama->id, $this->esi->id]);

        expect($done)->toBe(['sent' => 1, 'skipped' => 1]);
        Notification::assertSentTo([$this->mother, $this->father], FeeReminder::class);
        $sms = SmsMessage::sole();
        expect($sms->to)->toBe('+233244000111')->and($sms->message)->toContain("Ama's school fees balance is GH₵1,100.00");
    });

    it('does not remind the same child twice within three days', function () {
        app(SendFeeReminders::class)->handle($this->bursar, [$this->ama->id]);
        expect(app(SendFeeReminders::class)->handle($this->bursar, [$this->ama->id]))->toBe(['sent' => 0, 'skipped' => 1]);

        $this->travel(4)->days();
        expect(app(SendFeeReminders::class)->handle($this->bursar, [$this->ama->id])['sent'])->toBe(1);
    });

    it('is for finance staff only', function () {
        $teacher = staffWith(RoleKey::ClassTeacher);

        app(SendFeeReminders::class)->handle($teacher, [$this->ama->id]);
    })->throws(AuthorizationException::class);

    it('sends from the screen to the families chosen', function () {
        $this->actingAs($this->bursar);

        Livewire::test(Debtors::class)
            ->assertSee('Akosua Owusu')
            ->call('selectAll')
            ->assertSet('selected', [(string) $this->ama->id])
            ->call('remind');

        expect(SmsMessage::count())->toBe(1);
    });
});

it('exports to Excel and PDF', function () {
    reportBill($this->ama);
    $this->actingAs($this->bursar);

    $this->get('http://greenhill.localhost/reports/debtors/export?format=xlsx')->assertOk()->assertDownload();
    $this->get('http://greenhill.localhost/reports/debtors/export?format=pdf&overdue=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
});
