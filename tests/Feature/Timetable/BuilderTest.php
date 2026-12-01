<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Staff\AssignTeacher;
use App\Actions\Timetable\CopyTimetable;
use App\Actions\Timetable\FindClashes;
use App\Actions\Timetable\PlaceLesson;
use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\SavePeriodTargets;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Enums\RoleKey;
use App\Enums\TimetableStatus;
use App\Livewire\Timetable\Builder;
use App\Models\BellPeriod;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 10 (timetable) step 3: the builder. Primary classes follow the Primary day (Period 1 is
| 08:15–08:50), SHS the Secondary day (Period 1 07:45–08:25, Period 3 09:05–09:45).
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);
    app(SavePeriodTargets::class)->fillDefaults($this->admin);

    $this->timetable = TimetableRules::forTerm(Term::current()->sole());
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->shs1 = chatStream('SHS 1');
    $this->maths = Subject::where('name', 'Mathematics')->sole();
    $this->english = Subject::where('name', 'English Language')->sole();
    $this->mrAddo = Staff::factory()->for($this->school)->create(['first_name' => 'Kojo', 'last_name' => 'Addo']);
    app(AssignTeacher::class)->handle($this->p4, $this->maths, $this->mrAddo);
    app(AssignTeacher::class)->handle($this->p5, $this->maths, $this->mrAddo);
});

function lessonPeriod(Stream $stream, int $n): BellPeriod
{
    return TimetableRules::scheduleFor($stream->schoolClass)->periods->where('kind', PeriodKind::Lesson)->values()[$n - 1];
}

function placeIt(Stream $stream, Subject $subject, int $day, int $period, bool $block = false): array
{
    return app(PlaceLesson::class)->handle(test()->admin, test()->timetable, $stream, $day, lessonPeriod($stream, $period), $subject, $block);
}

describe('placing lessons', function () {
    it('puts a subject in a period, and replaces what was there', function () {
        placeIt($this->p4, $this->maths, 1, 1);
        $result = placeIt($this->p4, $this->english, 1, 1);

        expect(TimetableLesson::where('stream_id', $this->p4->id)->pluck('subject_id')->all())->toBe([$this->english->id])
            ->and($result['warnings'])->toContain('No teacher for English Language in Primary 4A yet. Assign one under Staff.');
    });

    it('refuses a teacher in two classes at the same time', function () {
        placeIt($this->p4, $this->maths, 1, 1);

        expect(fn () => placeIt($this->p5, $this->maths, 1, 1))
            ->toThrow(ValidationException::class, 'Kojo Addo is teaching Mathematics to Primary 4A then (08:15–08:50).');
        placeIt($this->p5, $this->maths, 1, 2); // the next period is fine
        placeIt($this->p5, $this->maths, 2, 1); // so is Tuesday
        expect(TimetableLesson::count())->toBe(3);
    });

    it('compares real times between classes on different school days', function () {
        $coreMaths = Subject::where('name', 'Core Mathematics')->sole();
        app(AssignTeacher::class)->handle($this->shs1, $coreMaths, $this->mrAddo);
        placeIt($this->p4, $this->maths, 1, 1); // 08:15–08:50

        expect(fn () => placeIt($this->shs1, $coreMaths, 1, 1))->toThrow(ValidationException::class, 'teaching Mathematics to Primary 4A'); // 07:45–08:25 overlaps
        expect(fn () => placeIt($this->shs1, $coreMaths, 1, 2))->toThrow(ValidationException::class); // 08:25–09:05 overlaps
        placeIt($this->shs1, $coreMaths, 1, 3); // 09:05–09:45 does not
    });

    it('warns when a subject goes over its periods a week, and when a teacher\'s day gets long', function () {
        foreach (range(1, 5) as $day) {
            placeIt($this->p4, $this->maths, $day, 1);
        }
        placeIt($this->p4, $this->maths, 1, 2);
        $result = placeIt($this->p4, $this->maths, 2, 2);
        expect($result['warnings'])->toBe(['Mathematics now has 7 periods; the target is 6.']);

        // Mr Addo on Wednesday: Primary 4A in Period 1 (above), Primary 5A in Periods 2 to 7,
        // seven lessons; then an eighth.
        foreach (range(2, 7) as $period) {
            placeIt($this->p5, $this->maths, 3, $period);
        }
        $result = placeIt($this->p5, $this->maths, 3, 8);
        expect($result['warnings'])->toContain('Kojo Addo now has 8 lessons on Wednesday.');
    });

    it('refuses a break, another school day\'s period, a subject the class does not take, and Saturday', function () {
        $break = TimetableRules::scheduleFor($this->p4->schoolClass)->periods->firstWhere('kind', PeriodKind::Break);
        $place = fn ($period, $subject = null, $day = 1) => app(PlaceLesson::class)->handle($this->admin, $this->timetable, $this->p4, $day, $period, $subject ?? $this->maths);

        expect(fn () => $place($break))->toThrow(ValidationException::class, 'not one of Primary 4\'s lesson periods')
            ->and(fn () => $place(lessonPeriod($this->shs1, 1)))->toThrow(ValidationException::class, 'lesson periods')
            ->and(fn () => $place(lessonPeriod($this->p4, 1), Subject::where('name', 'Physics')->sole()))->toThrow(ValidationException::class, 'does not take Physics')
            ->and(fn () => $place(lessonPeriod($this->p4, 1), null, 6))->toThrow(ValidationException::class, 'Monday to Friday');
    });

    it('is only for staff who manage settings', function () {
        $teacher = User::factory()->for($this->school)->create();
        $teacher->assignRole(RoleKey::ClassTeacher->value);

        app(PlaceLesson::class)->handle($teacher, $this->timetable, $this->p4, 1, lessonPeriod($this->p4, 1), $this->maths);
    })->throws(AuthorizationException::class);
});

describe('SHS elective blocks', function () {
    it('lets electives share a period, and keeps core subjects whole-class', function () {
        $physics = Subject::where('name', 'Physics')->sole();
        $economics = Subject::where('name', 'Economics')->sole();
        $english = $this->english;

        placeIt($this->shs1, $physics, 1, 4);
        placeIt($this->shs1, $economics, 1, 4, block: true);
        expect(TimetableLesson::where(['stream_id' => $this->shs1->id, 'weekday' => 1])->count())->toBe(2);

        expect(fn () => placeIt($this->shs1, $english, 1, 4, block: true))->toThrow(ValidationException::class, 'Only SHS electives share a period')
            ->and(fn () => placeIt($this->shs1, $physics, 1, 4, block: true))->toThrow(ValidationException::class, 'already in this period');

        placeIt($this->p4, $this->maths, 1, 1);
        expect(fn () => placeIt($this->p4, $english, 1, 1, block: true))->toThrow(ValidationException::class, 'Only SHS electives');
    });
});

describe('the whole timetable', function () {
    it('finds clashes made by a changed teaching assignment', function () {
        $science = Subject::where('name', 'Science')->sole();
        placeIt($this->p4, $this->maths, 1, 1);
        placeIt($this->p5, $science, 1, 1); // no teacher yet, so no clash
        expect(app(FindClashes::class)->handle($this->timetable))->toBe([]);

        app(AssignTeacher::class)->handle($this->p5, $science, $this->mrAddo);
        $clashes = app(FindClashes::class)->handle($this->timetable);

        expect($clashes)->toHaveCount(1)
            ->and($clashes[0]['teacher']->is($this->mrAddo))->toBeTrue()
            ->and($clashes[0]['weekday'])->toBe(1);
    });

    it('copies another term\'s timetable into an empty one', function () {
        placeIt($this->p4, $this->maths, 1, 1);
        placeIt($this->p4, $this->english, 2, 3);
        $second = TimetableRules::forTerm(Term::orderBy('starts_on')->skip(1)->first());

        expect(app(CopyTimetable::class)->handle($this->admin, $this->timetable, $second))->toBe(2)
            ->and($second->lessons()->count())->toBe(2)
            ->and(fn () => app(CopyTimetable::class)->handle($this->admin, $this->timetable, $second))->toThrow(ValidationException::class, 'already has lessons');
    });

    it('logs changes only once the timetable is published', function () {
        placeIt($this->p4, $this->maths, 1, 1);
        expect(Activity::where('event', 'lesson_placed')->count())->toBe(0);

        $this->timetable->forceFill(['status' => TimetableStatus::Published])->save();
        placeIt($this->p4, $this->english, 1, 2);
        app(PlaceLesson::class)->remove($this->admin, TimetableLesson::where('subject_id', $this->maths->id)->sole());

        expect(Activity::where('log_name', 'timetable')->whereIn('event', ['lesson_placed', 'lesson_removed'])->pluck('event')->all())->toBe(['lesson_placed', 'lesson_removed']);
    });

    it('protects periods and classes that have lessons', function () {
        placeIt($this->p4, $this->maths, 1, 1);
        $schedule = TimetableRules::scheduleFor($this->p4->schoolClass);
        $rows = $schedule->periods->reject(fn ($p) => $p->is(lessonPeriod($this->p4, 1)))
            ->map(fn ($p) => ['id' => $p->id, 'kind' => $p->kind->value, 'label' => $p->label, 'starts_at' => substr($p->starts_at, 0, 5), 'ends_at' => substr($p->ends_at, 0, 5)])->values()->all();

        expect(fn () => app(SaveBellSchedule::class)->handle($this->admin, ['name' => $schedule->name, 'periods' => $rows], $schedule))
            ->toThrow(ValidationException::class, 'Period 1 has lessons')
            ->and(fn () => app(SaveBellSchedule::class)->assign($this->admin, SchoolClass::where('name', 'Primary 4')->sole(), null))
            ->toThrow(ValidationException::class, 'has lessons');
    });
});

it('builds a class\'s week on screen', function () {
    app(AssignTeacher::class)->handle($this->p5, $this->english, Staff::factory()->for($this->school)->create());
    placeIt($this->p4, $this->maths, 1, 1);

    $screen = Livewire::actingAs($this->admin)->test(Builder::class, ['streamId' => (string) $this->p5->id])
        ->assertSee('Mathematics')->assertSee('0/6')->assertSee('Kojo Addo')
        ->call('choose', $this->maths->id)
        ->assertSee('Teacher busy'); // Monday, Period 1: Mr Addo is in Primary 4A

    $screen->call('place', 1, lessonPeriod($this->p5, 1)->id); // refused: a danger toast, nothing placed
    expect(TimetableLesson::where('stream_id', $this->p5->id)->count())->toBe(0);

    $screen->call('place', 1, lessonPeriod($this->p5, 2)->id)->assertSee('1/6');
    $lesson = TimetableLesson::where('stream_id', $this->p5->id)->sole();
    $screen->call('remove', $lesson->id)->assertSee('0/6');

    expect(Timetable::count())->toBe(1);
    $this->actingAs(User::factory()->for($this->school)->create())->get(route('timetable.build'))->assertForbidden();
});
