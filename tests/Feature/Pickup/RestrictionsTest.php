<?php

require_once __DIR__.'/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Pickup\RegisterSubstitute;
use App\Actions\Pickup\SetPickupRestriction;
use App\Enums\RoleKey;
use App\Livewire\Pickup\Restrictions;
use App\Models\Activity;
use App\Models\PickupRestriction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 4: restrictions. Only heads and administrators set or lift them; parents never
| see them and cannot authorise a restricted phone number.
*/

beforeEach(function () {
    setUpPickupSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->mother = chatParent($this->ama);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
});

function restrict(User $by, array $data = []): PickupRestriction
{
    return app(SetPickupRestriction::class)->handle($by, test()->ama, [
        'name' => 'Kwabena Owusu', 'phone' => '0244999000', 'description' => 'Father', 'reason' => 'Court order of 12 Oct 2026, copy on file', ...$data,
    ]);
}

it('lets a head set and lift a restriction, keeping it and logging both', function () {
    $restriction = restrict($this->head);
    expect($restriction->phone)->toBe('+233244999000');

    app(SetPickupRestriction::class)->lift($this->head, $restriction);

    expect($restriction->fresh()->lifted_at)->not->toBeNull()
        ->and(PickupRestriction::inForce()->count())->toBe(0)
        ->and(fn () => $restriction->delete())->toThrow(LogicException::class)
        ->and(Activity::where('subject_type', $restriction->getMorphClass())->where('subject_id', $restriction->id)->count())->toBe(2);
});

it('is not for class teachers, and needs a reason', function () {
    $teacher = userOf(chatTeacher('Yaw Mensah', classOf: $this->p4));

    expect(fn () => restrict($teacher))->toThrow(AuthorizationException::class)
        ->and(fn () => restrict($this->head, ['reason' => '']))->toThrow(ValidationException::class);
});

it('stops a parent authorising a restricted number, without saying why', function () {
    restrict($this->head);

    expect(fn () => addPickupPerson($this->mother, [$this->ama], ['phone' => '0244999000']))->toThrow(ValidationException::class, 'contact the school office')
        ->and(fn () => app(RegisterSubstitute::class)->handle($this->mother, ['name' => 'Kwabena', 'phone' => '0244999000', 'relationship' => 'Father', 'student_ids' => [$this->ama->id]]))
        ->toThrow(ValidationException::class, 'contact the school office');
});

it('never shows restrictions in the parent app', function () {
    restrict($this->head);
    $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

    foreach (['pickup-persons', 'substitutes', "children/{$this->ama->id}", 'notifications'] as $path) {
        expect($this->getJson("http://greenhill.localhost/api/v1/{$path}")->assertOk()->getContent())
            ->not->toContain('Kwabena')->not->toContain('Court order');
    }
});

it('adds and lifts restrictions on the screen', function () {
    $this->actingAs($this->head);

    $page = Livewire::test(Restrictions::class)
        ->call('startAdd')
        ->set('studentSearch', 'Ama')
        ->assertSee('Ama Owusu')
        ->call('choose', $this->ama->id)
        ->set('form.name', 'Kwabena Owusu')
        ->set('form.reason', 'Court order on file')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Kwabena Owusu');

    $page->call('lift', PickupRestriction::sole()->id)->assertDontSee('Kwabena Owusu');
});

it('is forbidden to class teachers on the screen', function () {
    $this->actingAs(userOf(chatTeacher('Yaw Mensah', classOf: $this->p4)));

    Livewire::test(Restrictions::class)->assertForbidden();
});

it('lets a head change the substitute cut-off', function () {
    $this->actingAs($this->head);

    Livewire::test(Restrictions::class)
        ->assertSet('cutoff', '13:00')
        ->set('cutoff', '12:30')
        ->call('saveCutoff')
        ->assertHasNoErrors()
        ->set('cutoff', 'noon')
        ->call('saveCutoff')
        ->assertHasErrors('cutoff');

    expect(RegisterSubstitute::cutoff($this->school->fresh()->settings ?? []))->toBe('12:30');
});
