<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Pickup\HandoverRules;
use App\Actions\Pickup\RegisterSubstitute;
use App\Actions\Pickup\ReleaseChild;
use App\Actions\Pickup\RemovePickupPerson;
use App\Actions\Pickup\SetPickupRestriction;
use App\Enums\PickupCollector;
use App\Enums\RoleKey;
use App\Livewire\Pickup\Handover;
use App\Models\Pickup;
use App\Models\User;
use App\Notifications\ChildCollected;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 5: the handover screen. A child goes only to someone on their list today, after
| a face check and the PIN or code; restrictions always win; every handover is recorded and the
| guardians told; a child who cannot be released is held.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);
    $this->mother = chatParent($this->ama);
    $this->classTeacher = userOf(chatTeacher('Yaw Mensah', classOf: $this->p4));
    $this->gate = User::factory()->for($this->school)->create(['name' => 'Gate Officer']);
    $this->gate->assignRole(RoleKey::GateStaff->value);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);

    $this->aunt = activePickupPerson($this->mother, [$this->ama]);
    $this->pin = (string) $this->sms->lastCodeTo('+233244555666');
});

function release(User $by, PickupCollector $kind, array $input): Pickup
{
    return app(ReleaseChild::class)->handle($by, test()->ama, $kind, $input);
}

describe('who uses the screen', function () {
    it('gives gate staff and heads the whole school, class teachers their own class', function () {
        expect(HandoverRules::canHandle($this->gate, $this->kofi))->toBeTrue()
            ->and(HandoverRules::canHandle($this->head, $this->kofi))->toBeTrue()
            ->and(HandoverRules::canHandle($this->classTeacher, $this->ama))->toBeTrue()
            ->and(HandoverRules::canHandle($this->classTeacher, $this->kofi))->toBeFalse();
    });

    it('refuses a class teacher releasing a child from another class', function () {
        app(ReleaseChild::class)->handle($this->classTeacher, $this->kofi, PickupCollector::Guardian, ['id' => 1, 'face_checked' => true]);
    })->throws(AuthorizationException::class);
});

describe('releasing to a pickup person', function () {
    it('needs the PIN and the face check, records it, verifies them the first time, and tells the guardians', function () {
        Notification::fake();

        expect(fn () => release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => '000000', 'face_checked' => true]))
            ->toThrow(ValidationException::class, 'PIN is not right')
            ->and(fn () => release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => $this->pin]))
            ->toThrow(ValidationException::class, 'face');

        $pickup = release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => $this->pin, 'face_checked' => true]);

        expect($pickup->outcome)->toBe(Pickup::RELEASED)
            ->and($pickup->collector_name)->toBe('Abena Mensah')
            ->and($pickup->handled_by)->toBe($this->gate->id)
            ->and($pickup->code_checked && $pickup->face_checked)->toBeTrue()
            ->and($this->aunt->fresh()->verified_by)->toBe($this->gate->id)
            ->and(fn () => $pickup->update(['notes' => 'x']))->toThrow(LogicException::class);
        Notification::assertSentTo($this->mother, ChildCollected::class, fn ($n) => str_contains($n->toArray($this->mother)['message'], 'Ama was collected at 09:00 by Abena Mensah (Aunt)'));
    });

    it('locks the person after five wrong PINs for the day', function () {
        foreach (range(1, 5) as $i) {
            try {
                release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => '000000', 'face_checked' => true]);
            } catch (ValidationException) {
            }
        }

        release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => $this->pin, 'face_checked' => true]);
    })->throws(ValidationException::class, 'Too many wrong codes');

    it('refuses a removed person, and one whose dates have not started', function () {
        app(RemovePickupPerson::class)->handle($this->mother, $this->aunt->fresh());
        expect(fn () => release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => $this->pin, 'face_checked' => true]))
            ->toThrow(ValidationException::class, 'may not collect');

        $later = activePickupPerson($this->mother, [$this->ama], ['phone' => '0244777000', 'valid_from' => '2026-11-02', 'valid_until' => '2026-11-06']);
        expect(HandoverRules::optionsFor($this->ama, now()->toImmutable())['persons']->pluck('pickup_person_id')->all())->not->toContain($later->id);
    });
});

describe('restrictions always win', function () {
    it('takes a restricted person off the list and shows the restriction', function () {
        app(SetPickupRestriction::class)->handle($this->head, $this->ama, ['name' => 'Abena Mensah', 'phone' => '0244555666', 'reason' => 'Court order on file']);

        $options = HandoverRules::optionsFor($this->ama, now()->toImmutable());
        expect($options['restrictions'])->toHaveCount(1)
            ->and($options['persons'])->toHaveCount(0)
            ->and(fn () => release($this->gate, PickupCollector::PickupPerson, ['id' => $this->aunt->id, 'code' => $this->pin, 'face_checked' => true]))
            ->toThrow(ValidationException::class);
    });

    it('also blocks a restricted guardian', function () {
        $father = chatParent($this->ama, '+233244000222', name: 'Kwabena Owusu');
        app(SetPickupRestriction::class)->handle($this->head, $this->ama, ['name' => 'Kwabena Owusu', 'phone' => '0244000222', 'reason' => 'Court order on file']);

        expect(HandoverRules::optionsFor($this->ama, now()->toImmutable())['guardians']->pluck('guardian_id')->all())->toBe([$this->mother->id])
            ->and(fn () => release($this->gate, PickupCollector::Guardian, ['id' => $father->id, 'face_checked' => true]))->toThrow(ValidationException::class);
    });
});

describe('other handovers', function () {
    it('releases to a guardian allowed to pick up, after an identity check', function () {
        expect(fn () => release($this->gate, PickupCollector::Guardian, ['id' => $this->mother->id]))->toThrow(ValidationException::class);

        expect(release($this->gate, PickupCollector::Guardian, ['id' => $this->mother->id, 'face_checked' => true])->collector_relationship)->toBe('Mother');
    });

    it("uses up a substitute's one-time code", function () {
        $sub = app(RegisterSubstitute::class)->handle($this->mother, ['name' => 'Esi Badu', 'phone' => '0277123456', 'relationship' => 'Neighbour', 'student_ids' => [$this->ama->id]]);
        $code = (string) $this->sms->lastCodeTo('+233277123456');

        release($this->gate, PickupCollector::Substitute, ['id' => $sub->id, 'code' => $code, 'face_checked' => true]);

        expect($sub->fresh()->used_at)->not->toBeNull()
            ->and(fn () => app(ReleaseChild::class)->handle($this->gate, $this->ama, PickupCollector::Substitute, ['id' => $sub->id, 'code' => $code, 'face_checked' => true, 'again' => true]))
            ->toThrow(ValidationException::class, 'already collected');
    });

    it('warns before a second handover on the same day', function () {
        release($this->gate, PickupCollector::Guardian, ['id' => $this->mother->id, 'face_checked' => true]);

        expect(fn () => release($this->gate, PickupCollector::Guardian, ['id' => $this->mother->id, 'face_checked' => true]))->toThrow(ValidationException::class, 'already collected today')
            ->and(release($this->gate, PickupCollector::Guardian, ['id' => $this->mother->id, 'face_checked' => true, 'again' => true]))->toBeInstanceOf(Pickup::class);
    });

    it('holds a child who cannot be verified and tells the guardians', function () {
        Notification::fake();

        $held = app(ReleaseChild::class)->hold($this->gate, $this->ama, 'Unknown man', 'Did not know the PIN');

        expect($held->outcome)->toBe(Pickup::HELD)->and($held->collector_kind)->toBe(PickupCollector::NotVerified);
        Notification::assertSentTo($this->mother, ChildCollected::class, fn ($n) => str_contains($n->toArray($this->mother)['message'], 'has not been released'));
    });

    it('lets only a head release on their own decision, with a reason', function () {
        expect(fn () => release($this->gate, PickupCollector::HeadDecision, ['name' => 'Uncle Kojo', 'reason' => 'Mother phoned and confirmed']))->toThrow(AuthorizationException::class)
            ->and(fn () => release($this->head, PickupCollector::HeadDecision, ['name' => 'Uncle Kojo', 'reason' => 'ok']))->toThrow(ValidationException::class);

        expect(release($this->head, PickupCollector::HeadDecision, ['name' => 'Uncle Kojo', 'reason' => 'Mother phoned at 15:20 and confirmed'])->notes)->toContain('Mother phoned');
    });
});

describe('the screen', function () {
    it('finds the child, shows the list and restrictions, and releases', function () {
        app(SetPickupRestriction::class)->handle($this->head, $this->ama, ['name' => 'Kwabena Owusu', 'reason' => 'Court order on file']);
        $this->actingAs($this->gate);

        Livewire::test(Handover::class)
            ->set('search', 'Ama Owusu') // the full name, as staff type it
            ->assertSee('Ama Owusu')
            ->call('choose', $this->ama->id)
            ->assertSee('Must NOT collect: Kwabena Owusu')
            ->assertSee('Abena Mensah')
            ->assertSee('First pickup: compare the face carefully')
            ->set("codes.pickup_person-{$this->aunt->id}", $this->pin)
            ->set("faces.pickup_person-{$this->aunt->id}", true)
            ->call('release', 'pickup_person', $this->aunt->id)
            ->assertHasNoErrors()
            ->assertSet('studentId', null)
            ->assertSee('to Abena Mensah');

        expect(Pickup::sole()->handled_by)->toBe($this->gate->id);
    });

    it('shows a wrong PIN under the person', function () {
        $this->actingAs($this->gate);

        Livewire::withQueryParams(['child' => $this->ama->id])->test(Handover::class)
            ->set("codes.pickup_person-{$this->aunt->id}", '000000')
            ->set("faces.pickup_person-{$this->aunt->id}", true)
            ->call('release', 'pickup_person', $this->aunt->id)
            ->assertHasErrors("pickup_person-{$this->aunt->id}.code");
    });

    it("keeps a class teacher to their own class's children", function () {
        $this->actingAs($this->classTeacher);

        Livewire::test(Handover::class)->set('search', 'Kofi')->assertDontSee('Kofi Owusu');
        Livewire::withQueryParams(['child' => $this->kofi->id])->test(Handover::class)->assertSet('studentId', null);
    });

    it('is not for bursars', function () {
        $bursar = User::factory()->for($this->school)->withTwoFactor()->create();
        $bursar->assignRole(RoleKey::Bursar->value);
        $this->actingAs($bursar);

        Livewire::test(Handover::class)->assertForbidden();
    });
});
