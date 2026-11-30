<?php

require_once __DIR__.'/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Pickup\RegisterSubstitute;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Models\OneTimePickup;
use App\Models\User;
use App\Notifications\SubstituteRegistered;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/*
| Sprint 8 step 3: one-time substitutes. Named before the school's cut-off (default 13:00) for
| today, or a later day; a one-time code by SMS; class teachers and gate staff alerted.
*/

beforeEach(function () {
    setUpPickupSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->classTeacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->mother = chatParent($this->ama);
});

function nameSubstitute(array $data = []): OneTimePickup
{
    return app(RegisterSubstitute::class)->handle(test()->mother, [
        'name' => 'Esi Badu', 'phone' => '0277123456', 'relationship' => 'Neighbour', 'student_ids' => [test()->ama->id], ...$data,
    ]);
}

it('texts the substitute a one-time code for the day, keeping only its hash', function () {
    $substitute = nameSubstitute();

    $code = $this->sms->lastCodeTo('+233277123456');
    expect($substitute->pickup_on->toDateString())->toBe('2026-10-28')
        ->and($code)->toMatch('/^\d{6}$/')
        ->and(Hash::check((string) $code, $substitute->code_hash))->toBeTrue()
        ->and($substitute->toArray())->not->toHaveKey('code_hash')
        ->and($substitute->students()->pluck('students.id')->all())->toBe([$this->ama->id]);
});

it("refuses today's substitute after the cut-off, but allows another day", function () {
    $this->travelTo('2026-10-28 13:00:00');
    expect(fn () => nameSubstitute())->toThrow(ValidationException::class, 'before 13:00');

    expect(nameSubstitute(['pickup_on' => '2026-10-29'])->pickup_on->toDateString())->toBe('2026-10-29');
});

it("follows the school's own cut-off", function () {
    $this->school->forceFill(['settings' => [...($this->school->settings ?? []), 'pickup_substitute_cutoff' => '11:00']])->save();
    $this->travelTo('2026-10-28 11:30:00');

    nameSubstitute();
})->throws(ValidationException::class, 'before 11:00');

it('refuses a past day, a day more than two weeks ahead, and a guardian without full access', function () {
    $limited = chatParent($this->ama, '+233244000222', GuardianAccess::Limited, 'Kwame Owusu');

    expect(fn () => nameSubstitute(['pickup_on' => '2026-10-27']))->toThrow(ValidationException::class)
        ->and(fn () => nameSubstitute(['pickup_on' => '2026-11-20']))->toThrow(ValidationException::class)
        ->and(fn () => app(RegisterSubstitute::class)->handle($limited, ['name' => 'Esi Badu', 'phone' => '0277123456', 'relationship' => 'Neighbour', 'student_ids' => [$this->ama->id]]))
        ->toThrow(AuthorizationException::class);
});

it('alerts the class teacher and gate staff who turned notices on', function () {
    Notification::fake();
    $teacher = userOf($this->classTeacher);
    $teacher->updatePushSubscription('https://push.example.test/t', 'k', 'a', 'aes128gcm');
    $gate = User::factory()->for($this->school)->create();
    $gate->assignRole(RoleKey::GateStaff->value);
    $gate->updatePushSubscription('https://push.example.test/g', 'k', 'a', 'aes128gcm');
    $quiet = User::factory()->for($this->school)->create();
    $quiet->assignRole(RoleKey::GateStaff->value); // no device turned on

    nameSubstitute();

    Notification::assertSentTo([$teacher, $gate], SubstituteRegistered::class);
    Notification::assertNotSentTo($quiet, SubstituteRegistered::class);
});

it('lets the parent cancel before the pickup, keeping the record', function () {
    $substitute = nameSubstitute();

    app(RegisterSubstitute::class)->cancel($this->mother, $substitute);

    expect($substitute->fresh()->cancelled_at)->not->toBeNull()
        ->and(OneTimePickup::openOn(now()->toImmutable())->count())->toBe(0)
        ->and(fn () => $substitute->delete())->toThrow(LogicException::class);
});

it('names, lists and cancels a substitute in the parent app', function () {
    $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

    $id = $this->postJson('http://greenhill.localhost/api/v1/substitutes', [
        'name' => 'Esi Badu', 'phone' => '0277123456', 'relationship' => 'Neighbour', 'student_ids' => [$this->ama->id],
    ])->assertCreated()->assertJsonMissingPath('data.code_hash')->json('data.id');

    $this->getJson('http://greenhill.localhost/api/v1/substitutes')->assertOk()
        ->assertJsonPath('cutoff', '13:00')
        ->assertJsonPath('data.0.children.0.name', 'Ama');

    $this->deleteJson("http://greenhill.localhost/api/v1/substitutes/{$id}")->assertOk();
    $this->getJson('http://greenhill.localhost/api/v1/substitutes')->assertJsonCount(0, 'data');
});
