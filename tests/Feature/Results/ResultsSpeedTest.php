<?php

/*
| Sprint 6 step 8: working out a class's results and reading a report card take the same number
| of queries however big the class is. Each test measures a small and a large case.
*/

use App\Actions\Academic\CreateAcademicYear;
use App\Actions\Classes\GenerateDefaultClasses;
use App\Actions\Grading\SetUpDefaultGradeScales;
use App\Actions\Results\CompileClassResults;
use App\Actions\Roles\SeedDefaultRoles;
use App\Actions\Students\AdmitStudent;
use App\Actions\Subjects\GenerateDefaultSubjects;
use App\Enums\AcademicPeriodType;
use App\Enums\SchoolLevel;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TermResult;
use App\Support\Academic\DefaultCalendar;
use App\Support\Results\ReportCardData;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;

function rsQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * Adds students to the class, each with a result in every one of its first six subjects.
 */
function rsStudents(Stream $stream, int $count, string $prefix): void
{
    $subjects = Subject::orderBy('name')->take(6)->get();
    $term = Term::current()->sole();
    foreach (range(1, $count) as $i) {
        $student = app(AdmitStudent::class)->handle(['first_name' => "{$prefix}{$i}", 'last_name' => 'Antwi', 'stream_id' => $stream->id, 'admitted_on' => '2026-09-08']);
        foreach ($subjects as $subject) {
            TermResult::create([
                'term_id' => $term->id, 'stream_id' => $stream->id, 'subject_id' => $subject->id, 'student_id' => $student->id,
                'total' => (string) (40 + $i % 50), 'grade' => '5', 'grade_label' => 'Average', 'points' => 5, 'parts' => [],
            ]);
        }
    }
}

beforeEach(function () {
    $this->travelTo('2026-10-28 08:00:00');
    $this->school = School::factory()->active()->withLevels(SchoolLevel::Jhs)->create(['subdomain' => 'greenhill']);
    app(CurrentSchool::class)->set($this->school);
    app(SeedDefaultRoles::class)->handle($this->school);
    $calendar = DefaultCalendar::for(2026, AcademicPeriodType::Term);
    app(CreateAcademicYear::class)->handle($calendar['name'], $calendar['starts_on'], $calendar['ends_on'], $calendar['terms']);
    app(GenerateDefaultClasses::class)->handle();
    app(GenerateDefaultSubjects::class)->handle();
    app(SetUpDefaultGradeScales::class)->handle();
    $this->jhs1 = SchoolClass::where('name', 'JHS 1')->sole()->streams()->firstOrFail();
});

it('compiles a class of 5 or 45 students in the same number of queries', function () {
    $compile = fn () => rsQueries(fn () => app(CompileClassResults::class)->handle(Term::current()->sole(), $this->jhs1));

    rsStudents($this->jhs1, 5, 'Small');
    $compile(); // creates the cards
    $small = $compile();

    rsStudents($this->jhs1, 40, 'Large');
    $compile();
    $large = $compile();

    // Nothing changed since the last compile, so nothing is written: reads only, and they must not grow.
    expect($large)->toBe($small);
});

it('gathers one report card in the same number of queries whatever the class size', function () {
    $gather = fn () => rsQueries(fn () => ReportCardData::for($this->school, ReportCard::firstOrFail()));

    rsStudents($this->jhs1, 3, 'Small');
    app(CompileClassResults::class)->handle(Term::current()->sole(), $this->jhs1);
    $small = $gather();

    rsStudents($this->jhs1, 40, 'Large');
    app(CompileClassResults::class)->handle(Term::current()->sole(), $this->jhs1);
    $large = $gather();

    expect($large)->toBe($small)->and($small)->toBeLessThanOrEqual(20);
});
