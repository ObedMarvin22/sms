<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Staff\AssignTeacher;
use App\Actions\Timetable\PlaceLesson;
use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\SavePeriodTargets;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Enums\RoleKey;
use App\Enums\TimetableStatus;
use App\Livewire\Timetable\NowNext;
use App\Livewire\Timetable\View;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Support\Timetable\TeacherWeek;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| Sprint 10 (timetable) step 4: teachers' views, "now and next" and printing. Today is
| Wednesday 28 Oct 2026, 09:00: Primary Period 2 (08:50–09:25) is under way.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    app(SaveBellSchedule::class)->setUpDefaults($this->admin);
    app(SavePeriodTargets::class)->fillDefaults($this->admin);
    $this->timetable = TimetableRules::forTerm(Term::current()->sole())->load('term');

    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->addo = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics']);
    app(AssignTeacher::class)->handle($this->p5, Subject::where('name', 'Mathematics')->sole(), $this->addo);
    $this->mensah = chatTeacher('Ama Mensah', teaches: $this->p5, subjects: ['English Language']);

    $period = fn (Stream $s, int $n) => TimetableRules::scheduleFor($s->schoolClass)->periods->where('kind', PeriodKind::Lesson)->values()[$n - 1];
    $place = fn (Stream $s, string $subject, int $day, int $n) => app(PlaceLesson::class)->handle($this->admin, $this->timetable, $s, $day, $period($s, $n), Subject::where('name', $subject)->sole());
    $place($this->p4, 'Mathematics', 3, 2);  // Wednesday 08:50, now
    $place($this->p5, 'Mathematics', 3, 4);  // Wednesday 10:30, next
    $place($this->p4, 'Mathematics', 1, 1);  // Monday
    $place($this->p5, 'English Language', 3, 1);
});

function publish(): void
{
    test()->timetable->forceFill(['status' => TimetableStatus::Published])->save();
}

it('lists a teacher\'s week in time order, and the lesson now and next', function () {
    $week = TeacherWeek::for($this->timetable, $this->addo);

    expect($week->count())->toBe(3)
        ->and(array_map(fn ($l) => $l->stream->full_name, $week->days[3]))->toBe(['Primary 4A', 'Primary 5A'])
        ->and($week->days[2])->toBe([]);

    $day = $week->at(CarbonImmutable::parse('2026-10-28 09:00'));
    expect($day['now']->stream->full_name)->toBe('Primary 4A')
        ->and($day['next']->stream->full_name)->toBe('Primary 5A');

    $evening = $week->at(CarbonImmutable::parse('2026-10-28 16:00'));
    expect($evening['now'])->toBeNull()->and($evening['next'])->toBeNull();
});

it('shows teachers the timetable only once it is published, and heads the draft too', function () {
    $this->actingAs(userOf($this->addo));
    Livewire::test(View::class)->assertSee('not published yet');
    Livewire::actingAs($this->admin)->test(View::class, ['show' => 'class', 'streamId' => (string) $this->p4->id])
        ->assertSee('draft: teachers and parents cannot see it yet')->assertSee('Mathematics');

    publish();
    Livewire::actingAs(userOf($this->addo))->test(View::class)
        ->assertSee('Kojo Addo: 3 lessons a week')->assertSee('Primary 5A')->assertDontSee('not published yet');
});

it('lets a teacher open only the classes they teach, and heads any teacher', function () {
    publish();
    $p6 = chatStream('Primary 6');

    Livewire::actingAs(userOf($this->mensah))->test(View::class, ['show' => 'class', 'streamId' => (string) $p6->id])
        ->assertSet('streamId', (string) $this->p5->id) // not Primary 6: she does not teach it
        ->assertSee('English Language');
    Livewire::actingAs(userOf($this->mensah))->test(View::class, ['show' => 'teacher'])->assertSet('show', 'mine');

    Livewire::actingAs($this->admin)->test(View::class, ['show' => 'teacher', 'teacherId' => (string) $this->mensah->id])
        ->assertSee('Ama Mensah: 1 lesson a week');
});

it('prints a class, a teacher and the whole school, each only for those allowed', function () {
    publish();
    $mensah = userOf($this->mensah);

    $this->actingAs($mensah)->get(route('timetable.pdf.class', ['stream' => $this->p5->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($mensah)->get(route('timetable.pdf.class', ['stream' => $this->p4->id]))->assertForbidden();
    $this->actingAs($mensah)->get(route('timetable.pdf.teacher', ['staff' => $this->mensah->id]))->assertOk();
    $this->actingAs($mensah)->get(route('timetable.pdf.teacher', ['staff' => $this->addo->id]))->assertForbidden();
    $this->actingAs($mensah)->get(route('timetable.pdf.school'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('timetable.pdf.school'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('refuses the timetable to someone with no staff record', function () {
    $this->actingAs(User::factory()->for($this->school)->create())->get(route('timetable.view'))->assertForbidden();
});

it('puts now and next on a teacher\'s dashboard once published', function () {
    Livewire::withoutLazyLoading()->actingAs(userOf($this->addo))->test(NowNext::class)->assertDontSee('Your lessons today');

    publish();
    Livewire::withoutLazyLoading()->actingAs(userOf($this->addo))->test(NowNext::class)
        ->assertSee('Your lessons today')->assertSee('Mathematics, Primary 4A')->assertSee('08:50–09:25')->assertSee('Mathematics, Primary 5A');

    $this->actingAs(userOf($this->addo))->get('http://greenhill.localhost/dashboard')->assertOk()->assertSeeLivewire(NowNext::class);
});
