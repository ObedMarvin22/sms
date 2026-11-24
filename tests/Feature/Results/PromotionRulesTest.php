<?php

use App\Actions\Academic\CreateAcademicYear;
use App\Actions\Classes\GenerateDefaultClasses;
use App\Actions\Grading\SetUpDefaultGradeScales;
use App\Actions\Results\RecommendPromotions;
use App\Actions\Results\SetPromotionRule;
use App\Actions\Roles\SeedDefaultRoles;
use App\Actions\Students\AdmitStudent;
use App\Actions\Students\ApplyPromotions;
use App\Enums\AcademicPeriodType;
use App\Enums\EnrolmentStatus;
use App\Enums\ReportCardStatus;
use App\Enums\RoleKey;
use App\Enums\SchoolLevel;
use App\Livewire\Students\Promotion;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\Enrolment;
use App\Models\GradeScale;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Student;
use App\Models\User;
use App\Support\Academic\DefaultCalendar;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function promoUser(RoleKey $role): User
{
    $user = User::factory()->for(app(CurrentSchool::class)->require())->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

function promoYear(int $start): AcademicYear
{
    $calendar = DefaultCalendar::for($start, AcademicPeriodType::Term);

    return app(CreateAcademicYear::class)->handle($calendar['name'], $calendar['starts_on'], $calendar['ends_on'], $calendar['terms']);
}

/**
 * A student in the stream with one report card per given term average.
 *
 * @param  list<string>  $averages
 */
function promoPupil(string $first, Stream $stream, AcademicYear $year, array $averages): Student
{
    $student = app(AdmitStudent::class)->handle(['first_name' => $first, 'last_name' => 'Badu', 'stream_id' => $stream->id, 'admitted_on' => '2026-09-08']);
    foreach ($year->terms->values() as $i => $term) {
        if (isset($averages[$i])) {
            ReportCard::create(['term_id' => $term->id, 'stream_id' => $stream->id, 'student_id' => $student->id, 'status' => ReportCardStatus::Published, 'average' => $averages[$i]]);
        }
    }

    return $student;
}

beforeEach(function () {
    $this->travelTo('2027-07-20 09:00:00');
    $this->school = School::factory()->active()->withLevels(SchoolLevel::Kg, SchoolLevel::Primary)->create(['subdomain' => 'greenhill']);
    app(CurrentSchool::class)->set($this->school);
    app(SeedDefaultRoles::class)->handle($this->school);
    $this->year = promoYear(2026);
    $this->next = promoYear(2027);
    app(GenerateDefaultClasses::class)->handle();
    app(SetUpDefaultGradeScales::class)->handle();

    $this->p4 = SchoolClass::where('name', 'Primary 4')->sole()->streams()->firstOrFail();
    $this->p5 = SchoolClass::where('name', 'Primary 5')->sole()->streams()->firstOrFail();
    $this->head = promoUser(RoleKey::Headteacher);
    $this->admin = promoUser(RoleKey::Administrator);

    $this->ama = promoPupil('Ama', $this->p4, $this->year, ['72.00', '68.50', '75.00']); // year average 71.83
    $this->kofi = promoPupil('Kofi', $this->p4, $this->year, ['42.00', '48.00', '46.50']); // 45.50
    $this->esi = promoPupil('Esi', $this->p4, $this->year, ['49.00', '50.00']); // 49.50 rounds to 50
});

describe('the rule and the recommendation', function () {
    it('sets a minimum average per level, or none', function () {
        app(SetPromotionRule::class)->handle(SchoolLevel::Primary, '50');
        expect(GradeScale::where('level', SchoolLevel::Primary)->sole()->promotion_min_average)->toBe(50);

        app(SetPromotionRule::class)->handle(SchoolLevel::Primary, '');
        expect(GradeScale::where('level', SchoolLevel::Primary)->sole()->promotion_min_average)->toBeNull();

        expect(fn () => app(SetPromotionRule::class)->handle(SchoolLevel::Primary, '120'))->toThrow(ValidationException::class, 'from 1 to 100')
            ->and(fn () => app(SetPromotionRule::class)->handle(SchoolLevel::Kg, '50'))->toThrow(ValidationException::class, 'grade scale first');
    });

    it('recommends repeating below the minimum, using the year\'s average of term averages', function () {
        app(SetPromotionRule::class)->handle(SchoolLevel::Primary, '50');

        $rec = app(RecommendPromotions::class)->handle($this->p4, $this->year->id, [$this->ama->id, $this->kofi->id, $this->esi->id]);

        expect($rec[$this->ama->id])->toBe(['average' => 71.83, 'recommended' => 'promote', 'minimum' => 50])
            ->and($rec[$this->kofi->id])->toBe(['average' => 45.5, 'recommended' => 'repeat', 'minimum' => 50])
            ->and($rec[$this->esi->id]['recommended'])->toBe('promote'); // 49.5 rounds to 50
    });

    it('recommends everyone move up when the level has no rule', function () {
        $rec = app(RecommendPromotions::class)->handle($this->p4, $this->year->id, [$this->kofi->id]);

        expect($rec[$this->kofi->id]['recommended'])->toBe('promote');
    });
});

describe('applying the decisions', function () {
    beforeEach(fn () => app(SetPromotionRule::class)->handle(SchoolLevel::Primary, '50'));

    it('follows the recommendations for anyone who runs promotion', function () {
        app(ApplyPromotions::class)->handle($this->admin, $this->p4, $this->year, $this->next, [
            $this->ama->id => ['action' => 'promote', 'stream_id' => $this->p5->id],
            $this->kofi->id => ['action' => 'repeat', 'stream_id' => $this->p4->id],
        ]);

        // Kofi repeats: this year's place is marked repeated and next year he is in Primary 4 again.
        expect(Enrolment::where(['student_id' => $this->kofi->id, 'academic_year_id' => $this->year->id])->sole()->status)->toBe(EnrolmentStatus::Repeated)
            ->and(Enrolment::where(['student_id' => $this->kofi->id, 'academic_year_id' => $this->next->id])->sole()->stream_id)->toBe($this->p4->id);
    });

    it('lets only the head go against a recommendation, with a reason, and logs it', function () {
        $decisions = [$this->kofi->id => ['action' => 'promote', 'stream_id' => $this->p5->id]];

        expect(fn () => app(ApplyPromotions::class)->handle($this->admin, $this->p4, $this->year, $this->next, $decisions, 'Doing better now'))
            ->toThrow(ValidationException::class, 'Only the head can go against the recommendation for: Kofi Badu.')
            ->and(fn () => app(ApplyPromotions::class)->handle($this->head, $this->p4, $this->year, $this->next, $decisions))
            ->toThrow(ValidationException::class, 'Give a short reason');

        app(ApplyPromotions::class)->handle($this->head, $this->p4, $this->year, $this->next, $decisions, 'Was ill most of second term');

        $log = Activity::where('event', 'promotion_override')->sole();
        expect($log->properties['recommended'])->toBe('repeat')
            ->and($log->properties['decided'])->toBe('promote')
            ->and($log->properties['reason'])->toBe('Was ill most of second term')
            ->and($log->causer_id)->toBe($this->head->id)
            ->and(Enrolment::where(['student_id' => $this->kofi->id, 'academic_year_id' => $this->next->id])->sole()->stream_id)->toBe($this->p5->id);
    });
});

describe('the promotion page', function () {
    beforeEach(function () {
        app(SetPromotionRule::class)->handle(SchoolLevel::Primary, '50');
        $this->onSchool($this->school);
    });

    it('shows each year average and starts from the recommendation', function () {
        Livewire::actingAs($this->head)->test(Promotion::class)
            ->set('nextYearId', (string) $this->next->id)
            ->set('fromStreamId', (string) $this->p4->id)
            ->assertSee('Year average 71.8')->assertSee('Recommended to repeat (needs 50)')
            ->assertSet("decisions.{$this->kofi->id}.action", 'repeat')
            ->assertSet("decisions.{$this->ama->id}.action", 'promote')
            ->assertDontSeeHtml('data-test="override"')
            ->set("decisions.{$this->kofi->id}.action", 'promote')
            ->set("decisions.{$this->kofi->id}.stream_id", (string) $this->p5->id)
            ->assertSeeHtml('data-test="override"')
            ->call('promote')
            ->assertHasErrors('reason')
            ->set('reason', 'Strong in the last term')
            ->call('promote')
            ->assertHasNoErrors();

        expect(Activity::where('event', 'promotion_override')->count())->toBe(1);
    });
});
