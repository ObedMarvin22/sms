<?php

require_once __DIR__.'/../Reports/helpers.php';

use App\Actions\Admissions\ApplicationFee;
use App\Actions\Admissions\SaveIntake;
use App\Actions\Paystack\SettlePaystackTransaction;
use App\Actions\Reports\CollectionsReport;
use App\Enums\ApplicationStatus;
use App\Enums\PaystackTransactionStatus;
use App\Enums\RoleKey;
use App\Livewire\Admissions\Track;
use App\Livewire\Reports\Paystack;
use App\Models\AdmissionApplication;
use App\Models\AdmissionIntake;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaystackTransaction;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 11 (online admissions) step 3: the application fee. Paid online through the school's
| Paystack account or at the office, and never on a student's fee account.
*/

beforeEach(function () {
    config(['services.paystack.secret_key' => 'sk_test_admissions_example', 'services.paystack.base_url' => 'https://api.paystack.co']);
    Http::preventStrayRequests();
    Storage::fake('local');
    setUpFeeSchool(); // 28 Oct 2026
    $this->onSchool($this->school);
    $this->school->forceFill(['paystack_subaccount_code' => 'ACCT_greenhill'])->save();
    $this->paidAmount = null;

    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $intake = app(SaveIntake::class)->handle($this->admin, [
        'school_class_id' => $this->p1->id, 'entry_year' => '2027/2028', 'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'fee' => '150', 'documents' => '',
    ]);
    [$this->application, $this->key] = feeApplication($intake);
});

/**
 * An application as SubmitApplication leaves it, with its tracking key.
 *
 * @return array{AdmissionApplication, string}
 */
function feeApplication(AdmissionIntake $intake): array
{
    $key = 'tracking-key-for-tests-only-0000000000';
    $application = AdmissionApplication::create([
        'admission_intake_id' => $intake->id, 'reference' => 'GA-APP-2027-0001', 'tracking_hash' => hash('sha256', $key), 'status' => ApplicationStatus::Submitted,
        'first_name' => 'Abena', 'last_name' => 'Mensah', 'date_of_birth' => '2021-03-14', 'gender' => 'female', 'guardian_name' => 'Akosua Mensah',
        'relationship' => 'mother', 'phone' => '+233244123456', 'fee' => $intake->fee, 'phone_verified_at' => now(), 'submitted_at' => now(),
    ]);

    return [$application, $key];
}

function feePaystack(): void
{
    Http::fake([
        'api.paystack.co/transaction/initialize' => fn (Request $r) => Http::response(['status' => true, 'message' => 'ok', 'data' => [
            'authorization_url' => 'https://checkout.paystack.com/application', 'access_code' => 'application', 'reference' => $r['reference'],
        ]]),
        'api.paystack.co/transaction/verify/*' => fn (Request $r) => Http::response(['status' => true, 'message' => 'ok', 'data' => [
            'status' => 'success', 'currency' => 'GHS', 'paid_at' => '2026-10-28T09:30:00.000Z',
            'amount' => test()->paidAmount ?? PaystackTransaction::withoutGlobalScopes()->where('reference', basename(parse_url($r->url(), PHP_URL_PATH) ?: ''))->value('total'),
        ]]),
    ]);
}

describe('online', function () {
    it('records the fee on the application and nowhere on a student\'s fee account', function () {
        feePaystack();
        $transaction = app(ApplicationFee::class)->startOnline($this->application, 'http://greenhill.localhost/apply/GA-APP-2027-0001?key=x')['transaction'];

        expect($transaction->admission_application_id)->toBe($this->application->id)
            ->and($transaction->student_id)->toBeNull()
            ->and($transaction->lines()->count())->toBe(0)
            ->and($transaction->amount->pesewas)->toBe(15000);

        app(SettlePaystackTransaction::class)->handle($transaction);
        app(SettlePaystackTransaction::class)->handle($transaction->fresh()); // the webhook again: nothing more

        $application = $this->application->fresh();
        expect($application->fee_paid_at)->not->toBeNull()
            ->and($application->fee_method)->toBe('paystack')
            ->and($application->fee_reference)->toBe($transaction->reference)
            ->and($transaction->fresh()->status)->toBe(PaystackTransactionStatus::Success)
            ->and(Payment::count())->toBe(0)
            ->and(LedgerEntry::count())->toBe(0);
    });

    it('records nothing when Paystack received a different amount', function () {
        feePaystack();
        $transaction = app(ApplicationFee::class)->startOnline($this->application, 'http://greenhill.localhost/x')['transaction'];
        $this->paidAmount = 100;

        app(SettlePaystackTransaction::class)->handle($transaction);

        expect($transaction->fresh()->status)->toBe(PaystackTransactionStatus::Attention)
            ->and($this->application->fresh()->fee_paid_at)->toBeNull();
        $bursar = staffWith(RoleKey::Bursar);
        Livewire::actingAs($bursar)->test(Paystack::class)->assertSee('Abena Mensah (application GA-APP-2027-0001)');
    });

    it('is paid from the tracking page, and checked when Paystack sends the parent back', function () {
        feePaystack();
        $this->onSchool($this->school);

        Livewire::withQueryParams(['key' => $this->key])->test(Track::class, ['reference' => 'GA-APP-2027-0001'])
            ->assertSee('GH₵150.00')->assertSee('Pay by card or mobile money')
            ->call('pay')->assertRedirect('https://checkout.paystack.com/application');

        $transaction = PaystackTransaction::sole();
        $this->get("http://greenhill.localhost/apply/GA-APP-2027-0001?key={$this->key}&trxref={$transaction->reference}&reference={$transaction->reference}")
            ->assertOk()->assertSee('Paid 28 Oct 2026');
        expect($this->application->fresh()->fee_method)->toBe('paystack');
    });

    it('says to pay at the office when the school cannot take online payments', function () {
        $this->school->forceFill(['paystack_subaccount_code' => null])->save();

        app(ApplicationFee::class)->startOnline($this->application, 'http://greenhill.localhost/x');
    })->throws(ValidationException::class, 'pay at the school office');
});

describe('at the office', function () {
    it('lets staff who record payments mark it paid, once, logged', function () {
        $bursar = staffWith(RoleKey::Bursar);

        app(ApplicationFee::class)->recordAtOffice($bursar, $this->application, 'momo', '7712345');

        $application = $this->application->fresh();
        expect($application->fee_method)->toBe('momo')->and($application->fee_reference)->toBe('7712345')->and($application->fee_recorded_by)->toBe($bursar->id)
            ->and(LedgerEntry::count())->toBe(0)
            ->and(fn () => app(ApplicationFee::class)->recordAtOffice($bursar, $application, 'cash'))->toThrow(ValidationException::class, 'already paid');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admissions', 'event' => 'fee_paid']);
    });

    it('needs a reference for mobile money and bank, and no Paystack', function (string $method, string $error) {
        app(ApplicationFee::class)->recordAtOffice(staffWith(RoleKey::Bursar), $this->application, $method);
    })->with([['momo', 'Enter the'], ['paystack', 'Choose cash'], ['cheque', 'Choose cash']])->throws(ValidationException::class);

    it('is not for staff who do not record payments', function () {
        app(ApplicationFee::class)->recordAtOffice($this->admin, $this->application, 'cash');
    })->throws(AuthorizationException::class);
});

it('shows application fees on their own line in the collections report', function () {
    app(ApplicationFee::class)->recordAtOffice(staffWith(RoleKey::Bursar), $this->application, 'cash');
    reportFees($this->p1, ['Tuition' => '1000']);
    $ama = feeStudent('Ama');
    reportBill($ama);
    reportPay(staffWith(RoleKey::Bursar), $ama, '500');

    $report = app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31');

    expect($report['total']->pesewas)->toBe(50000) // students' fees only
        ->and($report['applications'])->toEqual(['count' => 1, 'total' => Money::pesewas(15000)])
        ->and(app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31', 'momo')['applications']['count'])->toBe(0);
});
