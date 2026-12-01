<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Paystack\ResolvePaystackAttention;
use App\Enums\PaystackTransactionStatus;
use App\Enums\RoleKey;
use App\Livewire\Fees\Payments;
use App\Livewire\Reports\Paystack;
use App\Models\Activity;
use App\Models\PaystackTransaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 9 step 4: Paystack reconciliation. Flagged transactions are resolved with a logged
| note and drop off the Payments warning; abandoned checkouts are listed for information.
*/

beforeEach(function () {
    setUpFeeSchool();
    $this->onSchool($this->school);
    $this->bursar = staffWith(RoleKey::Bursar);
    $this->ama = feeStudent('Ama');
    $this->flagged = PaystackTransaction::factory()->for($this->school)->create([
        'student_id' => $this->ama->id, 'status' => PaystackTransactionStatus::Attention->value,
        'attention' => 'Paystack received GH₵400.00 but GH₵500.00 was expected. Nothing was recorded.',
    ]);
});

it('resolves a flagged transaction with a note, and logs it', function () {
    app(ResolvePaystackAttention::class)->handle($this->bursar, $this->flagged, 'Called Paystack; parent refunded the GH₵400.');

    $t = $this->flagged->fresh();
    expect($t->resolved_by)->toBe($this->bursar->id)
        ->and($t->attention)->not->toBeNull() // the history stays
        ->and(ResolvePaystackAttention::open()->count())->toBe(0)
        ->and(Activity::where('event', 'paystack_resolved')->sole()->properties['resolution'])->toBe('Called Paystack; parent refunded the GH₵400.');
});

it('needs a note, finance staff, and an open flag', function () {
    expect(fn () => app(ResolvePaystackAttention::class)->handle($this->bursar, $this->flagged, ''))->toThrow(ValidationException::class)
        ->and(fn () => app(ResolvePaystackAttention::class)->handle(staffWith(RoleKey::ClassTeacher), $this->flagged, 'Checked it'))->toThrow(AuthorizationException::class);

    app(ResolvePaystackAttention::class)->handle($this->bursar, $this->flagged, 'Checked with Paystack');
    expect(fn () => app(ResolvePaystackAttention::class)->handle($this->bursar, $this->flagged->fresh(), 'Again'))->toThrow(ValidationException::class);
});

it('drops a resolved transaction from the Payments warning', function () {
    $this->actingAs($this->bursar);
    Livewire::test(Payments::class)->assertSeeHtml('data-test="needs-attention"');

    app(ResolvePaystackAttention::class)->handle($this->bursar, $this->flagged, 'Checked with Paystack');
    Livewire::test(Payments::class)->assertDontSeeHtml('data-test="needs-attention"');
});

it('lists flagged and abandoned payments on the screen and resolves from it', function () {
    $this->travel(-2)->days();
    PaystackTransaction::factory()->for($this->school)->create(['student_id' => $this->ama->id, 'status' => PaystackTransactionStatus::Pending->value]);
    $this->travel(2)->days();
    $this->actingAs($this->bursar);

    Livewire::test(Paystack::class)
        ->assertSee('Nothing was recorded.')
        ->assertSee('Started but not finished')
        ->call('resolve', $this->flagged->id)
        ->assertHasErrors("notes.{$this->flagged->id}")
        ->set("notes.{$this->flagged->id}", 'Parent refunded by Paystack')
        ->call('resolve', $this->flagged->id)
        ->assertHasNoErrors()
        ->assertSee('Nothing needs attention');
});
