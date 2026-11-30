<?php

require_once __DIR__.'/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Pickup\ConfirmPickupPerson;
use App\Actions\Pickup\RegisterPickupPerson;
use App\Actions\Pickup\RemovePickupPerson;
use App\Enums\GuardianAccess;
use App\Enums\PickupPersonStatus;
use App\Models\Activity;
use App\Models\PickupPerson;
use App\Models\User;
use App\Notifications\PickupPersonChanged;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
| Sprint 8 step 2: pickup persons. A parent with full access registers someone for some of
| their children; an SMS code confirms it; the person gets a personal PIN; removal is at once;
| every guardian of the children is told.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p4);
    $this->mother = chatParent($this->ama);
    chatParent($this->kofi); // the mother has both children
    $this->father = chatParent($this->ama, '+233244000222', GuardianAccess::Limited, 'Kwame Owusu');
});

describe('registering', function () {
    it('waits as pending and texts the parent a 6-digit code', function () {
        $person = addPickupPerson($this->mother, [$this->ama, $this->kofi]);

        expect($person->status)->toBe(PickupPersonStatus::Pending)
            ->and($person->phone)->toBe('+233244555666')
            ->and($person->links()->count())->toBe(2)
            ->and($this->sms->lastCodeTo('+233244000111'))->toMatch('/^\d{6}$/');
        Storage::disk('local')->assertExists((string) $person->photo_path);
    });

    it('needs a photo for a permanent person, but not for set dates', function () {
        expect(fn () => addPickupPerson($this->mother, [$this->ama], photo: false))->toThrow(ValidationException::class, 'photo');

        $dated = addPickupPerson($this->mother, [$this->ama], ['valid_from' => '2026-10-29', 'valid_until' => '2026-10-30'], photo: false);
        expect($dated->links()->sole()->valid_until?->toDateString())->toBe('2026-10-30');
    });

    it('needs the vehicle for a driver or rider', function () {
        expect(fn () => addPickupPerson($this->mother, [$this->ama], ['kind' => 'driver']))->toThrow(ValidationException::class, 'vehicle');

        $driver = addPickupPerson($this->mother, [$this->ama], ['kind' => 'driver', 'vehicle_type' => 'Silver Corolla', 'vehicle_plate' => 'gr 1234-24']);
        expect($driver->vehicle_plate)->toBe('GR 1234-24');
    });

    it('refuses a guardian without full access, and children who are not theirs', function () {
        $other = chatChild('Esi', $this->p4);

        expect(fn () => addPickupPerson($this->father, [$this->ama]))->toThrow(AuthorizationException::class)
            ->and(fn () => addPickupPerson($this->mother, [$other]))->toThrow(AuthorizationException::class);
    });

    it('refuses a photo that is not an image, and the parent\'s own number', function () {
        expect(fn () => app(RegisterPickupPerson::class)->handle($this->mother, [
            'name' => 'Abena', 'phone' => '0244555666', 'relationship' => 'Aunt', 'kind' => 'relative', 'student_ids' => [$this->ama->id],
        ], UploadedFile::fake()->createWithContent('photo.pdf', "%PDF-1.4\n")))->toThrow(ValidationException::class, 'photo')
            ->and(fn () => addPickupPerson($this->mother, [$this->ama], ['phone' => '0244000111']))->toThrow(ValidationException::class, 'own number');
    });
});

describe('confirming', function () {
    it('activates the person, texts them a PIN, keeps only its hash, and tells every guardian', function () {
        Notification::fake();
        $person = activePickupPerson($this->mother, [$this->ama]);

        $pin = $this->sms->lastCodeTo('+233244555666');
        expect($person->status)->toBe(PickupPersonStatus::Active)
            ->and($pin)->toMatch('/^\d{6}$/')
            ->and(Hash::check($pin, (string) $person->fresh()->pin_hash))->toBeTrue()
            ->and($person->fresh()->toArray())->not->toHaveKey('pin_hash');

        Notification::assertSentTo([$this->mother, $this->father], PickupPersonChanged::class);
    });

    it('refuses a wrong code, and ends the code after five wrong tries', function () {
        $person = addPickupPerson($this->mother, [$this->ama]);
        $right = $this->sms->lastCodeTo('+233244000111');

        foreach (range(1, 5) as $try) {
            expect(fn () => app(ConfirmPickupPerson::class)->handle($this->mother, $person->fresh(), $right === '000000' ? '111111' : '000000'))->toThrow(ValidationException::class);
        }
        expect(fn () => app(ConfirmPickupPerson::class)->handle($this->mother, $person->fresh(), (string) $right))->toThrow(ValidationException::class, 'expired');

        app(ConfirmPickupPerson::class)->resendCode($this->mother, $person->fresh());
        app(ConfirmPickupPerson::class)->handle($this->mother, $person->fresh(), (string) $this->sms->lastCodeTo('+233244000111'));
        expect($person->fresh()->status)->toBe(PickupPersonStatus::Active);
    });

    it('expires the code after 10 minutes', function () {
        $person = addPickupPerson($this->mother, [$this->ama]);
        $this->travel(11)->minutes();

        app(ConfirmPickupPerson::class)->handle($this->mother, $person->fresh(), (string) $this->sms->lastCodeTo('+233244000111'));
    })->throws(ValidationException::class, 'expired');

    it('sends a new PIN that replaces the old one', function () {
        $person = activePickupPerson($this->mother, [$this->ama]);
        $old = $this->sms->lastCodeTo('+233244555666');

        app(ConfirmPickupPerson::class)->sendPin($person->fresh());
        $new = $this->sms->lastCodeTo('+233244555666');

        expect(Hash::check((string) $new, (string) $person->fresh()->pin_hash))->toBeTrue()
            ->and($old === $new || ! Hash::check((string) $old, (string) $person->fresh()->pin_hash))->toBeTrue();
    });
});

describe('removing', function () {
    it('takes effect at once, keeps the record, tells every guardian, and is logged', function () {
        $person = activePickupPerson($this->mother, [$this->ama]);
        Notification::fake();

        app(RemovePickupPerson::class)->handle($this->mother, $person->fresh());

        $person = $person->fresh();
        expect($person->status)->toBe(PickupPersonStatus::Removed)
            ->and($person->pin_hash)->toBeNull()
            ->and(PickupPerson::count())->toBe(1)
            ->and(fn () => $person->delete())->toThrow(LogicException::class)
            ->and(Activity::where('subject_type', $person->getMorphClass())->where('subject_id', $person->id)->where('attribute_changes->attributes->status', 'removed')->exists())->toBeTrue();
        Notification::assertSentTo([$this->mother, $this->father], PickupPersonChanged::class, fn ($n) => $n->change === 'removed');
    });

    it('can be done by the other full-access guardian, not by a limited one', function () {
        $person = activePickupPerson($this->mother, [$this->ama]);
        $stepdad = chatParent($this->ama, '+233244000333', GuardianAccess::Full, 'Yaw Boateng');

        expect(fn () => app(RemovePickupPerson::class)->handle($this->father, $person->fresh()))->toThrow(AuthorizationException::class);
        app(RemovePickupPerson::class)->handle($stepdad, $person->fresh());
        expect($person->fresh()->status)->toBe(PickupPersonStatus::Removed);
    });
});

describe('the parent app', function () {
    beforeEach(function () {
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));
    });

    it('adds, confirms, lists and removes a person', function () {
        $id = $this->post('http://greenhill.localhost/api/v1/pickup-persons', [
            'name' => 'Kojo Driver', 'phone' => '0201234567', 'relationship' => 'Family driver', 'kind' => 'driver',
            'vehicle_type' => 'White Hyundai', 'vehicle_plate' => 'GT 4455-22', 'student_ids' => [$this->ama->id, $this->kofi->id],
            'photo' => UploadedFile::fake()->image('kojo.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->postJson("http://greenhill.localhost/api/v1/pickup-persons/{$id}/confirm", ['code' => $this->sms->lastCodeTo('+233244000111')])
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonMissingPath('data.pin_hash');

        $this->getJson('http://greenhill.localhost/api/v1/pickup-persons')->assertOk()
            ->assertJsonPath('data.0.vehicle', 'White Hyundai GT 4455-22')
            ->assertJsonCount(2, 'data.0.children')
            ->assertJsonPath('can_manage', [$this->ama->id, $this->kofi->id]);

        $this->get("http://greenhill.localhost/api/v1/pickup-persons/{$id}/photo")->assertOk();
        $this->deleteJson("http://greenhill.localhost/api/v1/pickup-persons/{$id}")->assertOk();
        $this->getJson('http://greenhill.localhost/api/v1/pickup-persons')->assertJsonCount(0, 'data');
    });

    it("shows the pickup change in the other guardian's notices", function () {
        activePickupPerson($this->mother, [$this->ama]);
        $this->app['auth']->forgetGuards();
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->father->user_id), 'test'));

        $this->getJson('http://greenhill.localhost/api/v1/notifications')->assertOk()
            ->assertJsonPath('data.0.kind', 'pickup')
            ->assertJsonPath('data.0.message', 'Akosua Owusu added Abena Mensah (Aunt) to collect Ama.');
    });

    it("never shows another family's pickup person", function () {
        $esi = chatChild('Esi', $this->p4);
        $other = chatParent($esi, '+233244000999', name: 'Adwoa Addo');
        $theirs = activePickupPerson($other, [$esi], ['phone' => '0244777888']);

        $this->getJson('http://greenhill.localhost/api/v1/pickup-persons')->assertJsonCount(0, 'data');
        $this->deleteJson("http://greenhill.localhost/api/v1/pickup-persons/{$theirs->id}")->assertNotFound();
        $this->get("http://greenhill.localhost/api/v1/pickup-persons/{$theirs->id}/photo")->assertNotFound();
    });
});
