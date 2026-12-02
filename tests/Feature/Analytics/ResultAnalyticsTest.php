<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Analytics\ResultFigures;
use App\Enums\RoleKey;
use App\Livewire\Analytics\Results;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TermResult;
use App\Models\User;
use Livewire\Livewire;

/*
| Sprint 13 (analytics) step 5: results. The first term is "last term" here and the second term
| "this term", so there is a term to compare with.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
    $this->p4 = chatStream('Primary 4');
    $this->p6 = chatStream('Primary 6');
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: $this->p4, subjects: ['English Language']);
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics']);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: $this->p6, subjects: ['Mathematics', 'English Language']);
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p4);
    $this->esi = chatChild('Esi', $this->p6);
    [$this->last, $this->now] = Term::orderBy('starts_on')->take(2)->get()->all();
});

function analyticsResult(Term $term, $student, $stream, string $subject, float $total): void
{
    TermResult::create(['term_id' => $term->id, 'stream_id' => $stream->id, 'subject_id' => Subject::where('name', $subject)->sole()->id,
        'student_id' => $student->id, 'total' => number_format($total, 2, '.', ''), 'parts' => []]);
}

function analyticsSeedResults(): void
{
    $t = test();
    // This term: Ama 82 / 64, Kofi 45 / 51, Esi 70 / 38.
    analyticsResult($t->now, $t->ama, $t->p4, 'Mathematics', 82);
    analyticsResult($t->now, $t->ama, $t->p4, 'English Language', 64);
    analyticsResult($t->now, $t->kofi, $t->p4, 'Mathematics', 45);
    analyticsResult($t->now, $t->kofi, $t->p4, 'English Language', 51);
    analyticsResult($t->now, $t->esi, $t->p6, 'Mathematics', 70);
    analyticsResult($t->now, $t->esi, $t->p6, 'English Language', 38);
    // Last term: Ama 70 / 60, Kofi 66 / 64 (his average falls 17), Esi 60 / 50.
    analyticsResult($t->last, $t->ama, $t->p4, 'Mathematics', 70);
    analyticsResult($t->last, $t->ama, $t->p4, 'English Language', 60);
    analyticsResult($t->last, $t->kofi, $t->p4, 'Mathematics', 66);
    analyticsResult($t->last, $t->kofi, $t->p4, 'English Language', 64);
    analyticsResult($t->last, $t->esi, $t->p6, 'Mathematics', 60);
    analyticsResult($t->last, $t->esi, $t->p6, 'English Language', 50);
}

function analyticsResultFigures(?int $classId = null): array
{
    return app(ResultFigures::class)->handle(test()->now, $classId);
}

it('gives the average, pass rate and pupils, against last term', function () {
    analyticsSeedResults();
    $f = analyticsResultFigures();

    expect($f['count'])->toBe(6)
        ->and($f['average'])->toBe(58.3) // 350 / 6
        ->and($f['pass'])->toBe(66.7)    // 4 of 6 at 50 or more
        ->and($f['pupils'])->toBe(3)
        ->and($f['previous'])->toBe(['name' => $this->last->name, 'average' => 61.7, 'pass' => 100.0]);
});

it('breaks results down by class and by subject, strongest subject first, with score bands', function () {
    analyticsSeedResults();
    $f = analyticsResultFigures();

    expect(array_map(fn ($c) => [$c['label'], $c['average'], $c['pass'], $c['before']], $f['classes']))->toBe([
        ['Primary 4', 60.5, 75.0, 65.0],
        ['Primary 6', 54.0, 50.0, 55.0],
    ])->and(array_map(fn ($s) => [$s['label'], $s['average'], $s['bands']], $f['subjects']))->toBe([
        ['Mathematics', 65.7, [1, 1, 0, 0, 1]],      // 82, 70, 45
        ['English Language', 51.0, [0, 0, 1, 1, 1]], // 64, 51, 38
    ]);
});

it('lists pupils whose average fell by ten points or more', function () {
    analyticsSeedResults();

    expect(analyticsResultFigures()['falling'])->toBe([
        ['student_id' => $this->kofi->id, 'name' => 'Kofi Owusu', 'stream' => $this->p4->full_name, 'before' => 65.0, 'now' => 48.0, 'change' => -17.0],
    ]);
});

it('gives each teacher the results of what they taught', function () {
    analyticsSeedResults();
    $teachers = collect(analyticsResultFigures()['teachers'])->keyBy('name');

    expect($teachers['Kojo Addo'])->toMatchArray(['average' => 63.5, 'pass' => 50.0, 'count' => 2, 'teaches' => 'Mathematics'])
        ->and($teachers['Abena Asante'])->toMatchArray(['average' => 57.5, 'count' => 2])
        ->and($teachers['Kofi Owusu'])->toMatchArray(['average' => 54.0, 'count' => 2, 'teaches' => 'English Language, Mathematics']);
});

it('narrows to one class', function () {
    analyticsSeedResults();

    expect(analyticsResultFigures($this->p6->school_class_id))->toMatchArray(['count' => 2, 'average' => 54.0, 'pupils' => 1]);
});

describe('the page', function () {
    it('shows heads the figures, teacher results marked for internal use', function () {
        analyticsSeedResults();

        Livewire::actingAs($this->head)->withQueryParams(['term' => $this->now->id])->test(Results::class)
            ->assertSee('Average score')->assertSee('58.3')->assertSee('By subject')->assertSee('How results spread')
            ->assertSee('This term against '.$this->last->name)->assertSee('Kofi Owusu')->assertSee('-17.0')
            ->assertSee('For internal use')
            ->set('teacherSort', 'average')->assertSeeInOrder(['Kojo Addo', 'Abena Asante']);
    });

    it('says when there are no results yet', function () {
        Livewire::actingAs($this->head)->test(Results::class)->assertSee('No results for this term yet');
    });

    it('is closed to teachers', function () {
        $this->actingAs(userOf($this->mrAddo))->get('http://greenhill.localhost/analytics/results')->assertForbidden();
        $this->actingAs($this->head)->get('http://greenhill.localhost/analytics/results')->assertOk();
    });
});
