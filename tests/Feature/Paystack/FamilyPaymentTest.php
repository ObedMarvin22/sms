<?php

require_once __DIR__.'/../Reports/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Paystack\SetPaystackChargePayer;
use App\Actions\Paystack\SettlePaystackTransaction;
use App\Actions\Reports\CollectionsReport;
use App\Enums\GuardianAccess;
use App\Enums\LedgerEntryType;
use App\Enums\PaystackTransactionStatus;
use App\Enums\RoleKey;
use App\Livewire\Reports\Paystack;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaystackTransaction;
use App\Models\PaystackTransactionLine;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Parent app 2, step 4: one online payment for several children. One Paystack checkout, and
| once Paystack confirms it, a receipt and a ledger entry for each child.
*/

beforeEach(function () {
    $this->paid = null;
    config(['services.paystack.secret_key' => 'sk_test_family_example', 'services.paystack.base_url' => 'https://api.paystack.co']);
    Http::preventStrayRequests();
    Storage::fake('local');

    setUpFeeSchool(); // 28 Oct 2026
    $this->onSchool($this->school);
    $this->school->forceFill(['paystack_subaccount_code' => 'ACCT_greenhill'])->save();
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
    reportBill($this->ama);
    reportBill($this->kofi);
    $this->mother = chatParent($this->ama, '+233244000111');
    chatParent($this->kofi, '+233244000111'); // the same mother
    $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));
});

/**
 * Paystack's answers: a page for every checkout, and "paid" for the amount the test wants.
 */
function familyPaystack(string $status = 'success'): void
{
    Http::fake([
        'api.paystack.co/transaction/initialize' => fn (Request $r) => Http::response(['status' => true, 'message' => 'ok', 'data' => [
            'authorization_url' => 'https://checkout.paystack.com/family', 'access_code' => 'family', 'reference' => $r['reference'],
        ]]),
        'api.paystack.co/transaction/verify/*' => fn (Request $r) => Http::response(['status' => true, 'message' => 'ok', 'data' => [
            'status' => $status,
            // What Paystack says it received: the checkout's total, unless the test set ->paid.
            'amount' => test()->paid ?? PaystackTransaction::withoutGlobalScopes()->where('reference', basename(parse_url($r->url(), PHP_URL_PATH) ?: ''))->value('total'),
            'currency' => 'GHS',
            'paid_at' => '2026-10-28T09:30:00.000Z',
        ]]),
    ]);
}

function payForBoth(array $amounts = ['600.00', '1,100.00']): PaystackTransaction
{
    test()->postJson('http://greenhill.localhost/api/v1/payments', ['lines' => [
        ['student_id' => test()->ama->id, 'amount' => $amounts[0]],
        ['student_id' => test()->kofi->id, 'amount' => $amounts[1]],
    ]])->assertCreated();

    return PaystackTransaction::latest('id')->firstOrFail();
}

it('starts one checkout for several children, with a line for each', function () {
    familyPaystack();

    $this->postJson('http://greenhill.localhost/api/v1/payments', ['lines' => [
        ['student_id' => $this->ama->id, 'amount' => '600.00'],
        ['student_id' => $this->kofi->id, 'amount' => '1100'],
    ]])->assertCreated()
        ->assertJsonPath('data.authorization_url', 'https://checkout.paystack.com/family')
        ->assertJsonPath('data.amount.pesewas', 170000)
        ->assertJsonPath('data.total.pesewas', 170000)
        ->assertJsonPath('data.lines.1.name', 'Kofi');

    $transaction = PaystackTransaction::sole();
    expect($transaction->student_id)->toBeNull()
        ->and($transaction->lines->map(fn ($l) => [$l->student_id, $l->amount->pesewas])->all())->toBe([[$this->ama->id, 60000], [$this->kofi->id, 110000]])
        ->and($transaction->childNames())->toBe('Ama Mensah and Kofi Mensah');
});

it('works out the charge once, on the total, when the parent pays it', function () {
    familyPaystack();
    app(SetPaystackChargePayer::class)->handle($this->school, 'parent');

    $transaction = payForBoth(['500', '500']);

    expect($transaction->amount->pesewas)->toBe(100000)
        ->and($transaction->charge->pesewas)->toBeGreaterThan(0)
        ->and($transaction->total->pesewas)->toBe(100000 + $transaction->charge->pesewas)
        ->and(PaystackTransactionLine::sum('amount'))->toEqual(100000);
});

it('gives each child their own receipt and ledger entry once Paystack confirms, once', function () {
    familyPaystack();
    $transaction = payForBoth();

    app(SettlePaystackTransaction::class)->handle($transaction);
    app(SettlePaystackTransaction::class)->handle($transaction->fresh()); // the webhook again: nothing more

    $payments = Payment::orderBy('id')->get();
    expect($payments)->toHaveCount(2)
        ->and($payments->map(fn ($p) => [$p->student_id, $p->amount->pesewas, $p->reference])->all())->toBe([
            [$this->ama->id, 60000, "{$transaction->reference}-1"],
            [$this->kofi->id, 110000, "{$transaction->reference}-2"],
        ])
        ->and($payments[0]->receipt_number)->not->toBe($payments[1]->receipt_number)
        ->and($payments[0]->note)->toBe('Part of one online payment of GH₵1,700.00 for Ama Mensah and Kofi Mensah.')
        ->and(LedgerEntry::where('type', LedgerEntryType::Payment)->pluck('amount', 'student_id')->map(fn ($m) => $m->pesewas)->all())
        ->toEqual([$this->ama->id => -60000, $this->kofi->id => -110000])
        ->and(LedgerEntry::balanceFor($this->ama->id)->pesewas)->toBe(50000)
        ->and(LedgerEntry::balanceFor($this->kofi->id)->pesewas)->toBe(0);

    $transaction->refresh();
    expect($transaction->status)->toBe(PaystackTransactionStatus::Success)
        ->and($transaction->payment_id)->toBe($payments[0]->id)
        ->and($transaction->lines->pluck('payment_id')->all())->toBe($payments->modelKeys());

    // The return page lists each child's receipt.
    $this->get("http://greenhill.localhost/pay/return?reference={$transaction->reference}")->assertOk()
        ->assertSee($payments[0]->receipt_number)->assertSee($payments[1]->receipt_number)->assertSee('Ama Mensah and Kofi Mensah');
});

it('records nothing for anyone when Paystack received a different amount', function () {
    familyPaystack();
    $transaction = payForBoth();
    $this->paid = 100; // Paystack received GH₵1.00

    app(SettlePaystackTransaction::class)->handle($transaction);

    expect(Payment::count())->toBe(0)
        ->and($transaction->fresh()->status)->toBe(PaystackTransactionStatus::Attention);

    $bursar = staffWith(RoleKey::Bursar);
    Livewire::actingAs($bursar)->test(Paystack::class)->assertSee('Ama Mensah and Kofi Mensah');
});

it('counts the charge once in the collections report', function () {
    familyPaystack();
    app(SetPaystackChargePayer::class)->handle($this->school, 'parent');
    $transaction = payForBoth(['500', '500']);
    app(SettlePaystackTransaction::class)->handle($transaction);

    $report = app(CollectionsReport::class)->handle('2026-10-01', '2026-10-31');

    expect($report['charges']->pesewas)->toBe($transaction->fresh()->charge->pesewas)
        ->and($report['total']->pesewas)->toBe(100000);
});

it('refuses a child whose fees the parent cannot see, the same child twice, and no children', function () {
    familyPaystack();
    $esi = feeStudent('Esi');
    chatParent($esi, '+233244000111', GuardianAccess::Limited);

    $this->postJson('http://greenhill.localhost/api/v1/payments', ['lines' => [
        ['student_id' => $this->ama->id, 'amount' => '100'], ['student_id' => $esi->id, 'amount' => '100'],
    ]])->assertForbidden();
    $this->postJson('http://greenhill.localhost/api/v1/payments', ['lines' => [
        ['student_id' => $this->ama->id, 'amount' => '100'], ['student_id' => $this->ama->id, 'amount' => '100'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('lines.1.student_id');
    $this->postJson('http://greenhill.localhost/api/v1/payments', ['lines' => [
        ['student_id' => $this->ama->id, 'amount' => '100'], ['student_id' => $this->kofi->id, 'amount' => 'lots'],
    ]])->assertUnprocessable()->assertJsonValidationErrors('lines.1.amount');
    $this->postJson('http://greenhill.localhost/api/v1/payments', ['lines' => []])->assertUnprocessable();

    expect(PaystackTransaction::count())->toBe(0);
});

it('still settles a payment for one child made before lines existed', function () {
    familyPaystack();
    $old = PaystackTransaction::factory()->for($this->school)->create(['student_id' => $this->ama->id, 'amount' => 40000, 'total' => 40000, 'charge' => 0]);
    expect($old->lines()->count())->toBe(0);

    app(SettlePaystackTransaction::class)->handle($old);

    expect(Payment::sole()->only(['student_id', 'reference']))->toBe(['student_id' => $this->ama->id, 'reference' => $old->reference])
        ->and($old->lines()->sole()->payment_id)->toBe(Payment::sole()->id);
});
