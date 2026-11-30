<?php

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\Announcements\PermissionSlips;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\GuardianAccess;
use App\Enums\LedgerEntryType;
use App\Livewire\Announcements\Slips;
use App\Models\LedgerEntry;
use App\Models\PermissionSlip;
use App\Notifications\PermissionSlipSent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 8: permission slips. Sent to classes; one final answer per child from a
| full-access guardian; agreeing to a slip with a cost charges the child's fee account.
*/

beforeEach(function () {
    setUpPickupSchool(); // Wednesday 28 Oct 2026
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);
    $this->mother = chatParent($this->ama);
    $this->teacher = userOf(chatTeacher('Yaw Mensah', classOf: $this->p4));
});

function sendSlip(array $data = []): PermissionSlip
{
    return app(PermissionSlips::class)->send(test()->teacher, [
        'title' => 'Trip to the Accra Zoo', 'details' => 'Friday 6 Nov. Bring a packed lunch.',
        'stream_ids' => [test()->p4->id], 'answer_by' => '2026-11-03', 'cost' => '50.00', ...$data,
    ]);
}

it('lets a class teacher send to their own class, and tells its families', function () {
    Notification::fake();
    $slip = sendSlip();

    expect($slip->cost_pesewas)->toBe(5000);
    Notification::assertSentTo($this->mother, PermissionSlipSent::class);
    expect(fn () => sendSlip(['stream_ids' => [$this->p5->id]]))->toThrow(AuthorizationException::class);
});

it('charges the cost to the child\'s fees when a parent agrees, once', function () {
    $slip = sendSlip();

    $answer = app(PermissionSlips::class)->answer($this->mother, $slip, $this->ama, true);

    $entry = LedgerEntry::findOrFail($answer->ledger_entry_id);
    expect($entry->type)->toBe(LedgerEntryType::Adjustment)
        ->and($entry->amount->pesewas)->toBe(5000)
        ->and($entry->description)->toBe('Permission slip: Trip to the Accra Zoo')
        ->and(fn () => app(PermissionSlips::class)->answer($this->mother, $slip, $this->ama, false))->toThrow(ValidationException::class, 'already been given');
});

it('charges nothing when a parent declines, or for a free slip', function () {
    app(PermissionSlips::class)->answer($this->mother, sendSlip(), $this->ama, false);
    app(PermissionSlips::class)->answer($this->mother, sendSlip(['title' => 'Sports day', 'cost' => '']), $this->ama, true);

    expect(LedgerEntry::count())->toBe(0);
});

it('refuses a limited guardian, a child the slip is not for, and a closed slip', function () {
    $slip = sendSlip();
    $father = chatParent($this->ama, '+233244000222', GuardianAccess::Limited, 'Kwame Owusu');
    chatParent($this->kofi);

    expect(fn () => app(PermissionSlips::class)->answer($father, $slip, $this->ama, true))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PermissionSlips::class)->answer($this->mother, $slip, $this->kofi, true))->toThrow(AuthorizationException::class);

    $this->travelTo('2026-11-04 09:00:00');
    expect(fn () => app(PermissionSlips::class)->answer($this->mother, $slip, $this->ama, true))->toThrow(ValidationException::class, 'closed');
});

it('lists and answers slips in the parent app', function () {
    $slip = sendSlip();
    $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

    $this->getJson('http://greenhill.localhost/api/v1/slips')->assertOk()
        ->assertJsonPath('data.0.cost', 'GH₵50.00')
        ->assertJsonPath('data.0.children.0.name', 'Ama')
        ->assertJsonPath('data.0.children.0.answer', null);

    $this->postJson("http://greenhill.localhost/api/v1/slips/{$slip->id}/answer", ['student_id' => $this->ama->id, 'agreed' => true])
        ->assertCreated()->assertJsonPath('data.charged', true);
    $this->getJson('http://greenhill.localhost/api/v1/slips')->assertJsonPath('data.0.children.0.answer', 'agreed');
});

it('sends a slip and shows the answers on the staff screen', function () {
    $this->actingAs($this->teacher);

    $page = Livewire::test(Slips::class)
        ->call('startCreate')
        ->assertSet('form.stream_ids', [(string) $this->p4->id])
        ->set('form.title', 'Trip to the Accra Zoo')
        ->set('form.details', 'Friday 6 Nov. Bring a packed lunch.')
        ->set('form.answer_by', '2026-11-03')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Trip to the Accra Zoo');

    app(PermissionSlips::class)->answer($this->mother, PermissionSlip::sole(), $this->ama, true);
    $page->call('$refresh')->assertSee('1 agreed');
});
