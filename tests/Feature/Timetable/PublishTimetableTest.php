<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Staff\AssignTeacher;
use App\Actions\Timetable\PlaceLesson;
use App\Actions\Timetable\PublishTimetable;
use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\SavePeriodTargets;
use App\Actions\Timetable\TimetableRules;
use App\Enums\GuardianAccess;
use App\Enums\PeriodKind;
use App\Enums\RoleKey;
use App\Enums\TimetableStatus;
use App\Livewire\Timetable\Builder;
use App\Models\Programme;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 10 (timetable) step 5: publishing, and the child's timetable in the parent app.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);
    app(SavePeriodTargets::class)->fillDefaults($this->admin);
    $this->timetable = TimetableRules::forTerm(Term::current()->sole())->load('term');
    $this->shs1 = chatStream('SHS 1');
    $this->p4 = chatStream('Primary 4');
});

function putIn(Stream $stream, string $subject, int $day, int $n, bool $block = false): void
{
    $period = TimetableRules::scheduleFor($stream->schoolClass)->periods->where('kind', PeriodKind::Lesson)->values()[$n - 1];
    app(PlaceLesson::class)->handle(test()->admin, test()->timetable, $stream, $day, $period, Subject::where('name', $subject)->sole(), $block);
}

describe('publishing', function () {
    it('publishes a timetable with lessons and no clashes, once', function () {
        putIn($this->p4, 'Mathematics', 1, 1);

        app(PublishTimetable::class)->handle($this->admin, $this->timetable);

        expect($this->timetable->fresh()->status)->toBe(TimetableStatus::Published)
            ->and($this->timetable->fresh()->published_by)->toBe($this->admin->id)
            ->and(fn () => app(PublishTimetable::class)->handle($this->admin, $this->timetable->fresh()))->toThrow(ValidationException::class, 'already published');
    });

    it('refuses an empty timetable, and one with a teacher clash', function () {
        expect(fn () => app(PublishTimetable::class)->handle($this->admin, $this->timetable))->toThrow(ValidationException::class, 'Place some lessons');

        $maths = Subject::where('name', 'Mathematics')->sole();
        $science = Subject::where('name', 'Science')->sole();
        putIn($this->p4, 'Mathematics', 1, 1);
        putIn(chatStream('Primary 5'), 'Science', 1, 1);
        $teacher = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics']);
        app(AssignTeacher::class)->handle(chatStream('Primary 5'), $science, $teacher); // now in two places

        expect(fn () => app(PublishTimetable::class)->handle($this->admin, $this->timetable))->toThrow(ValidationException::class, 'Fix the teacher clash first');
    });

    it('publishes from the builder', function () {
        putIn($this->p4, 'Mathematics', 1, 1);

        Livewire::actingAs($this->admin)->test(Builder::class)->assertSee('Draft')->call('publish')->assertSee('Published');
        expect($this->timetable->fresh()->isPublished())->toBeTrue();
    });
});

describe('the parent app', function () {
    beforeEach(function () {
        $science = Programme::where('name', 'General Science')->sole();
        $this->esi = chatChild('Esi', $this->shs1, $science->id);
        $this->mother = chatParent($this->esi);
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));

        putIn($this->shs1, 'English Language', 1, 1);              // core: everyone
        putIn($this->shs1, 'Physics', 1, 4);                       // General Science elective
        putIn($this->shs1, 'Economics', 1, 4, block: true);        // another programme's elective
    });

    it('says the timetable is not ready while it is a draft', function () {
        $this->getJson("http://greenhill.localhost/api/v1/children/{$this->esi->id}/timetable")->assertOk()
            ->assertJsonPath('data', null)->assertJsonPath('message', 'The school has not published this term\'s timetable yet.');
    });

    it('shows the child\'s week once published, with only their own electives', function () {
        app(PublishTimetable::class)->handle($this->admin, $this->timetable);

        $response = $this->getJson("http://greenhill.localhost/api/v1/children/{$this->esi->id}/timetable")->assertOk()
            ->assertJsonPath('data.class', 'SHS 1A')->assertJsonPath('data.programme', 'General Science');
        $rows = collect($response->json('data.rows'));
        $first = $rows->firstWhere('label', 'Period 1');
        $fourth = $rows->firstWhere('label', 'Period 4');

        expect($rows->firstWhere('kind', 'break')['label'])->toBe('Break')
            ->and($first['starts_at'])->toBe('07:45')
            ->and(array_column($first['days']['1'], 'subject'))->toBe(['English Language'])
            ->and(array_column($fourth['days']['1'], 'subject'))->toBe(['Physics']) // not Economics
            ->and($fourth['days']['2'])->toBe([]);
    });

    it('is for guardians of the child only, limited access included', function () {
        app(PublishTimetable::class)->handle($this->admin, $this->timetable);
        $kofi = chatChild('Kofi', $this->p4);
        $this->getJson("http://greenhill.localhost/api/v1/children/{$kofi->id}/timetable")->assertNotFound();

        $father = chatParent($this->esi, '+233244000222', GuardianAccess::Limited, 'Kwame Owusu');
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($father->user_id), 'test'))
            ->getJson("http://greenhill.localhost/api/v1/children/{$this->esi->id}/timetable")->assertOk()->assertJsonPath('data.class', 'SHS 1A');
    });
});
