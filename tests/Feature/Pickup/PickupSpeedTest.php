<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Homework\SetHomework;
use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Pickup\HandoverRules;
use App\Enums\RoleKey;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 8 step 9: the gate and the parent app stay quick. The handover list and the parent's
| pickup and homework lists take the same number of queries however many people or items.
*/

function sprintQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p4);
    $this->mother = chatParent($this->ama);
    $this->father = chatParent($this->kofi, '+233244000222', name: 'Kwesi Boateng');
});

it('loads the handover list in the same number of queries for 1 or 8 pickup persons', function () {
    activePickupPerson($this->mother, [$this->ama], ['phone' => '0244600001']);
    foreach (range(2, 9) as $i) {
        activePickupPerson($this->father, [$this->kofi], ['phone' => sprintf('02446000%02d', $i)]);
    }

    $count = fn ($child) => sprintQueries(function () use ($child) {
        $options = HandoverRules::optionsFor($child, now()->toImmutable());
        $options['persons']->each(fn ($link) => [$link->person->name, $link->person->verified_at]);
        $options['guardians']->each(fn ($link) => $link->guardian->name);
    });

    expect($count($this->kofi))->toBe($count($this->ama));
});

it("serves the parent's homework list in the same number of queries for 2 or 20 items", function () {
    $head = User::factory()->for($this->school)->withTwoFactor()->create();
    $head->assignRole(RoleKey::Headteacher->value);
    $maths = Subject::where('name', 'Mathematics')->sole();
    $add = fn (int $n) => collect(range(1, $n))->each(fn ($i) => app(SetHomework::class)->handle($head, Term::current()->sole(), $this->p4, $maths, ['title' => "Homework {$i}"]));
    $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));
    $list = fn () => sprintQueries(fn () => $this->getJson("http://greenhill.localhost/api/v1/children/{$this->ama->id}/homework")->assertOk());

    $add(2);
    $list(); // warm-up: the first request also loads the permission cache
    $add(1);
    $few = $list();
    $add(17);

    expect($list())->toBe($few);
});
