<?php

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\Guardians\DetailChanges;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Livewire\Guardians\ChangeRequests;
use App\Models\DetailChangeRequest;
use App\Models\EmergencyContact;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 8: parents ask to update their contact details, a child's emergency contacts
| and medical notes; the school approves each change.
*/

beforeEach(function () {
    setUpPickupSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->mother = chatParent($this->ama);
    $this->office = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->office->assignRole(RoleKey::Administrator->value);
});

it("changes nothing until the office approves, then updates the parent's contact details", function () {
    $request = app(DetailChanges::class)->request($this->mother, 'contact', ['email' => 'akosua@example.com', 'address' => 'Spintex Road, Accra']);
    expect($this->mother->fresh()->email)->not->toBe('akosua@example.com');

    app(DetailChanges::class)->decide($this->office, $request, true);

    $mother = $this->mother->fresh();
    expect($mother->email)->toBe('akosua@example.com')
        ->and($mother->address)->toBe('Spintex Road, Accra')
        ->and($mother->phone)->toBe('+233244000111')
        ->and($request->fresh()->status)->toBe('approved');
});

it("replaces a child's emergency contacts and medical notes when approved", function () {
    $emergency = app(DetailChanges::class)->request($this->mother, 'emergency', ['contacts' => [
        ['name' => 'Grandma Esi', 'phone' => '0244111222', 'relationship' => 'Grandmother'],
        ['name' => '', 'phone' => '', 'relationship' => ''],
    ]], $this->ama);
    $medical = app(DetailChanges::class)->request($this->mother, 'medical', ['allergies' => 'Peanuts', 'medical_notes' => 'Carries an inhaler.'], $this->ama);

    app(DetailChanges::class)->decide($this->office, $emergency, true);
    app(DetailChanges::class)->decide($this->office, $medical, true);

    expect(EmergencyContact::where('student_id', $this->ama->id)->sole()->phone)->toBe('+233244111222')
        ->and($this->ama->fresh()->allergies)->toBe('Peanuts');
});

it('needs full access for a child, valid contacts, and a note to decline', function () {
    $father = chatParent($this->ama, '+233244000222', GuardianAccess::Limited, 'Kwame Owusu');
    $request = app(DetailChanges::class)->request($this->mother, 'medical', ['allergies' => 'Peanuts'], $this->ama);

    expect(fn () => app(DetailChanges::class)->request($father, 'medical', ['allergies' => 'Dust'], $this->ama))->toThrow(AuthorizationException::class)
        ->and(fn () => app(DetailChanges::class)->request($this->mother, 'emergency', ['contacts' => [['name' => 'X', 'phone' => '123', 'relationship' => 'Aunt']]], $this->ama))->toThrow(ValidationException::class)
        ->and(fn () => app(DetailChanges::class)->decide($this->office, $request, false))->toThrow(ValidationException::class, 'why')
        ->and(fn () => app(DetailChanges::class)->decide(userOf(chatTeacher('Yaw Mensah', classOf: $this->p4)), $request, true))->toThrow(AuthorizationException::class);
});

it('replaces a waiting request with a newer one', function () {
    $first = app(DetailChanges::class)->request($this->mother, 'medical', ['allergies' => 'Peanuts'], $this->ama);
    app(DetailChanges::class)->request($this->mother, 'medical', ['allergies' => 'Peanuts, eggs'], $this->ama);

    expect($first->fresh()->status)->toBe('declined')
        ->and(DetailChangeRequest::where('status', 'pending')->sole()->proposed['allergies'])->toBe('Peanuts, eggs');
});

it('shows details and takes requests in the parent app', function () {
    $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

    $this->getJson('http://greenhill.localhost/api/v1/details')->assertOk()
        ->assertJsonPath('children.0.name', 'Ama')
        ->assertJsonPath('children.0.emergency', []);

    $this->postJson('http://greenhill.localhost/api/v1/details', ['kind' => 'medical', 'student_id' => $this->ama->id, 'proposed' => ['allergies' => 'Peanuts']])
        ->assertCreated();
    $this->getJson('http://greenhill.localhost/api/v1/details')->assertJsonPath('requests.0.status', 'pending');
});

it('approves on the office screen, showing what changes', function () {
    $request = app(DetailChanges::class)->request($this->mother, 'medical', ['allergies' => 'Peanuts', 'medical_notes' => ''], $this->ama);
    $this->actingAs($this->office);

    Livewire::test(ChangeRequests::class)
        ->assertSee('Allergies and medical notes')
        ->assertSee('Peanuts')
        ->call('decide', $request->id, true)
        ->assertHasNoErrors();

    expect($this->ama->fresh()->allergies)->toBe('Peanuts');
});
