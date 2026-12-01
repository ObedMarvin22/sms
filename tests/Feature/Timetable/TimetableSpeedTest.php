<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Staff\AssignTeacher;
use App\Actions\Timetable\FindClashes;
use App\Actions\Timetable\PublishTimetable;
use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\SavePeriodTargets;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Enums\RoleKey;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TimetableLesson;
use App\Models\User;
use App\Support\Timetable\StreamWeek;
use Illuminate\Support\Facades\DB;

/*
| Sprint 10 step 6: the builder's week, the clash list and the parent's timetable take the same
| number of queries however full the timetable is.
*/

function ttQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);
    app(SavePeriodTargets::class)->fillDefaults($this->admin);
    $this->timetable = TimetableRules::forTerm(Term::current()->sole())->load('term');
    $this->p4 = chatStream('Primary 4');
    $this->child = chatChild('Ama', $this->p4);
    $this->mother = chatParent($this->child);
});

/**
 * Fills Primary 4A's first $days days, every period, each lesson with its own teacher.
 */
function fillDays(int $days): void
{
    $periods = TimetableRules::scheduleFor(test()->p4->schoolClass)->periods->where('kind', PeriodKind::Lesson)->values();
    $subjects = test()->p4->schoolClass->subjects()->get()->values();
    foreach ($subjects as $subject) {
        if (! TeachingAssignment::where(['stream_id' => test()->p4->id, 'subject_id' => $subject->id])->exists()) {
            app(AssignTeacher::class)->handle(test()->p4, $subject, Staff::factory()->for(test()->school)->create());
        }
    }
    TimetableLesson::where('timetable_id', test()->timetable->id)->delete();
    foreach (range(1, $days) as $day) {
        foreach ($periods as $i => $period) {
            TimetableLesson::create(['timetable_id' => test()->timetable->id, 'stream_id' => test()->p4->id, 'bell_period_id' => $period->id,
                'weekday' => $day, 'subject_id' => $subjects[($i + $day) % $subjects->count()]->id]);
        }
    }
}

it('builds a week, finds clashes and serves the parent in a fixed number of queries', function () {
    $maths = Subject::where('name', 'Mathematics')->sole();
    $measure = function () use ($maths): array {
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));

        return [
            'week' => ttQueries(fn () => StreamWeek::for($this->timetable, $this->p4, $maths->id)),
            'clashes' => ttQueries(fn () => app(FindClashes::class)->handle($this->timetable)),
            'parent' => ttQueries(fn () => $this->getJson("http://greenhill.localhost/api/v1/children/{$this->child->id}/timetable")->assertOk()),
        ];
    };

    fillDays(1);
    app(PublishTimetable::class)->handle($this->admin, $this->timetable);
    $measure(); // warm up: the permission cache loads on first use
    $small = $measure();

    fillDays(5);
    $large = $measure();

    expect($large)->toBe($small);
});
