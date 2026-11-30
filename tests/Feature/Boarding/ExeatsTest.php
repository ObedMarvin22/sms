<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Boarding\AllocateBed;
use App\Actions\Boarding\DecideExeat;
use App\Actions\Boarding\RequestExeat;
use App\Actions\Boarding\SetUpHouses;
use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Pickup\ReleaseChild;
use App\Enums\ExeatStatus;
use App\Enums\PickupCollector;
use App\Enums\RoleKey;
use App\Livewire\Boarding\Exeats;
use App\Models\Exeat;
use App\Models\User;
use App\Notifications\ExeatDecided;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 7: exeats. A parent asks; the boarder's house master or a head decides; the
| boarder leaves through the gate only on an approved exeat, with the person it names; the
| return is recorded.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->p6 = chatStream('Primary 6');
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);

    [$this->house, $beds] = boardingHouse();
    $this->master = chatTeacher('Kojo Addo', role: RoleKey::HouseMaster);
    app(SetUpHouses::class)->setMasters($this->house, [$this->master->id]);
    [$otherHouse, $otherBeds] = boardingHouse('Kwegyir House');
    $this->otherMaster = chatTeacher('Abena Kyei', role: RoleKey::HouseMaster);
    app(SetUpHouses::class)->setMasters($otherHouse, [$this->otherMaster->id]);

    $this->kwame = boarder('Kwame', $this->p6);
    app(AllocateBed::class)->handle($this->head, $this->kwame, $beds[0]);
    $this->mother = chatParent($this->kwame);
    $this->gate = User::factory()->for($this->school)->create();
    $this->gate->assignRole(RoleKey::GateStaff->value);
});

function askExeat(array $data = []): Exeat
{
    return app(RequestExeat::class)->handle(test()->mother, [
        'student_id' => test()->kwame->id, 'leaves_at' => '2026-10-30 15:00', 'returns_at' => '2026-11-01 17:00',
        'reason' => 'Family wedding in Kumasi', 'collector' => 'guardian:'.test()->mother->id, ...$data,
    ]);
}

describe('asking', function () {
    it('creates a pending exeat with the named collector', function () {
        $exeat = askExeat();

        expect($exeat->status)->toBe(ExeatStatus::Pending)->and($exeat->collector_name)->toBe('Akosua Owusu');
    });

    it('refuses a day student, a past time, a return before leaving, and a stranger as collector', function (array $data, string $error) {
        expect(fn () => askExeat($data))->toThrow(ValidationException::class, $error);
    })->with([
        [['leaves_at' => '2026-10-27 15:00'], 'passed'],
        [['returns_at' => '2026-10-30 14:00'], 'after leaving'],
        [['collector' => 'person:999'], 'Choose who will collect'],
    ]);

    it('is only for boarders', function () {
        $ama = chatChild('Ama', $this->p6);
        chatParent($ama);

        askExeat(['student_id' => $ama->id]);
    })->throws(ValidationException::class, 'day student');
});

describe('deciding', function () {
    it("lets the boarder's house master approve, and tells the parents", function () {
        Notification::fake();
        $exeat = app(DecideExeat::class)->handle(userOf($this->master), askExeat(), true, 'Safe journey');

        expect($exeat->status)->toBe(ExeatStatus::Approved)->and($exeat->decided_by)->toBe(userOf($this->master)->id);
        Notification::assertSentTo($this->mother, ExeatDecided::class);
    });

    it("refuses another house's master, but allows a head", function () {
        $exeat = askExeat();

        expect(fn () => app(DecideExeat::class)->handle(userOf($this->otherMaster), $exeat, true))->toThrow(AuthorizationException::class)
            ->and(app(DecideExeat::class)->handle($this->head, $exeat, true)->status)->toBe(ExeatStatus::Approved);
    });

    it('needs a reason to decline', function () {
        app(DecideExeat::class)->handle(userOf($this->master), askExeat(), false);
    })->throws(ValidationException::class, 'why');
});

describe('at the gate', function () {
    it('will not release a boarder without an approved exeat', function () {
        app(ReleaseChild::class)->handle($this->gate, $this->kwame, PickupCollector::Guardian, ['id' => $this->mother->id, 'face_checked' => true]);
    })->throws(ValidationException::class, 'no approved exeat');

    it('releases on the approved exeat to the named person, marks it out, then records the return', function () {
        $exeat = app(DecideExeat::class)->handle($this->head, askExeat(), true);
        $this->travelTo('2026-10-30 15:05:00');

        $pickup = app(ReleaseChild::class)->handle($this->gate, $this->kwame, PickupCollector::Guardian, ['id' => $this->mother->id, 'face_checked' => true]);

        $exeat = $exeat->fresh();
        expect($exeat->status)->toBe(ExeatStatus::Out)->and($exeat->pickup_id)->toBe($pickup->id);

        $this->travelTo('2026-11-01 18:00:00');
        expect($exeat->isOverdue())->toBeTrue();
        app(DecideExeat::class)->recordReturn(userOf($this->master), $exeat);
        expect($exeat->fresh()->status)->toBe(ExeatStatus::Returned);
    });

    it('refuses someone other than the person the exeat names', function () {
        $aunt = activePickupPerson($this->mother, [$this->kwame]);
        app(DecideExeat::class)->handle($this->head, askExeat(), true);
        $this->travelTo('2026-10-30 15:05:00');

        app(ReleaseChild::class)->handle($this->gate, $this->kwame, PickupCollector::PickupPerson, [
            'id' => $aunt->id, 'code' => $this->sms->lastCodeTo('+233244555666'), 'face_checked' => true,
        ]);
    })->throws(ValidationException::class, 'names Akosua Owusu');
});

describe('the apps', function () {
    it('asks, lists and cancels in the parent app, offering only allowed collectors', function () {
        $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

        $this->getJson('http://greenhill.localhost/api/v1/exeats')->assertOk()
            ->assertJsonPath('boarders.0.name', 'Kwame')
            ->assertJsonPath('boarders.0.collectors.0.value', 'guardian:'.$this->mother->id);

        $id = $this->postJson('http://greenhill.localhost/api/v1/exeats', [
            'student_id' => $this->kwame->id, 'leaves_at' => '2026-10-30T15:00', 'returns_at' => '2026-11-01T17:00',
            'reason' => 'Family wedding', 'collector' => 'guardian:'.$this->mother->id,
        ])->assertCreated()->json('data.id');

        $this->getJson('http://greenhill.localhost/api/v1/exeats')->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.can_cancel', true);
        $this->deleteJson("http://greenhill.localhost/api/v1/exeats/{$id}")->assertOk();
        expect(Exeat::sole()->status)->toBe(ExeatStatus::Cancelled);
    });

    it("shows the house master their house's requests and lets them decide", function () {
        $exeat = askExeat();
        $this->actingAs(userOf($this->master));

        Livewire::test(Exeats::class)
            ->assertSee('Kwame Owusu')
            ->call('decide', $exeat->id, false)
            ->assertHasErrors("notes.{$exeat->id}")
            ->call('decide', $exeat->id, true)
            ->assertHasNoErrors();

        expect($exeat->fresh()->status)->toBe(ExeatStatus::Approved);

        $this->actingAs(userOf($this->otherMaster));
        Livewire::test(Exeats::class)->set('show', 'approved')->assertDontSee('Kwame Owusu');
    });
});
