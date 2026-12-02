<?php

require_once __DIR__.'/../Reports/helpers.php';
require_once __DIR__.'/../Attendance/helpers.php';
require_once __DIR__.'/../Admissions/helpers.php';

use App\Actions\Admissions\SaveIntake;
use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Analytics\PeopleFigures;
use App\Actions\Analytics\ResultFigures;
use App\Actions\Analytics\SchoolOverview;
use App\Actions\Students\AdmitStudent;
use App\Enums\ApplicationStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\RoleKey;
use App\Livewire\Analytics\MyClass;
use App\Livewire\Analytics\People;
use App\Models\Enrolment;
use App\Models\SchoolClass;
use App\Models\Term;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 13 (analytics) step 6: pupils and families, the class teacher's panel, and taking the
| figures away. Now is Wednesday 28 Oct 2026, first term.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool();
    $this->onSchool($this->school);
    $this->head = staffWith(RoleKey::Headteacher);
    $this->stream = SchoolClass::where('name', 'Primary 1')->sole()->streams()->sole();
    $this->teacher = classTeacherOf($this->stream);
    $this->ama = feeStudent('Ama');
    $this->ama->forceFill(['gender' => 'female'])->save();
    $this->kofi = feeStudent('Kofi');
    $this->kofi->forceFill(['gender' => 'male'])->save();
    $this->esi = feeStudent('Esi');
    $this->esi->forceFill(['gender' => 'female'])->save();
    $this->term = Term::current()->sole();
});

it('counts pupils by class and gender, and who joined and left', function () {
    $yaw = app(AdmitStudent::class)->handle(['first_name' => 'Yaw', 'last_name' => 'Boateng', 'gender' => 'male', 'stream_id' => $this->stream->id, 'admitted_on' => '2026-10-05']);
    Enrolment::where('student_id', $this->esi->id)->update(['ends_on' => '2026-10-16', 'status' => EnrolmentStatus::TransferredOut->value, 'is_current' => false]);

    $f = app(PeopleFigures::class)->handle($this->term);

    expect($f['classes'])->toHaveCount(1)
        ->and($f['classes'][0])->toMatchArray(['label' => 'Primary 1', 'girls' => 1, 'boys' => 2, 'unknown' => 0, 'joined' => 1, 'left' => 1])
        ->and($f['totals'])->toBe(['girls' => 1, 'boys' => 2, 'unknown' => 0, 'joined' => 1, 'left' => 1]);
});

it('says where this year\'s applications stand', function () {
    $admin = staffWith(RoleKey::Administrator);
    $intake = app(SaveIntake::class)->handle($admin, [
        'school_class_id' => $this->p1->id, 'entry_year' => '2027/2028', 'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'fee' => '0', 'documents' => '',
    ]);
    admissionApplication($intake, 'Abena');
    admissionApplication($intake, 'Akua', ['status' => ApplicationStatus::Offered]);
    admissionApplication($intake, 'Adwoa', ['status' => ApplicationStatus::Admitted]);

    $f = app(PeopleFigures::class)->handle($this->term);
    $by = collect($f['applications'])->pluck('count', 'status');

    expect($f['received'])->toBe(3)->and($f['admitted'])->toBe(1)
        ->and($by['submitted'])->toBe(1)->and($by['offered'])->toBe(1)->and($by['declined'])->toBe(0);
});

it('shows heads the page, and keeps teachers out', function () {
    Livewire::actingAs($this->head)->test(People::class)->assertSee('On roll by class')->assertSee('Where applications stand')->assertSee('Download');
    $this->actingAs($this->teacher)->get('http://greenhill.localhost/analytics/people')->assertForbidden();
});

describe('the class teacher\'s panel', function () {
    it('shows their own class: attendance, today\'s register and pupils to follow up', function () {
        register($this->head, $this->stream, [$this->kofi->id => 'absent'], '2026-10-27', 'Entered from the paper register');

        Livewire::withoutLazyLoading()->actingAs($this->teacher)->test(MyClass::class)
            ->assertSee('My class: '.$this->stream->full_name)->assertSee('66.7%')
            ->assertSee('Take today\'s register')->assertSee('Pupils to follow up')->assertSee('Kofi Mensah')->assertDontSee('Ama Mensah');

        register($this->teacher, $this->stream);
        Livewire::withoutLazyLoading()->actingAs($this->teacher)->test(MyClass::class)->assertSee('Register taken today');
    });

    it('appears on the dashboard for class teachers only', function () {
        $this->actingAs($this->teacher)->get('http://greenhill.localhost/dashboard')->assertSee('analytics.my-class');
        $this->actingAs(staffWith(RoleKey::SubjectTeacher))->get('http://greenhill.localhost/dashboard')->assertDontSee('analytics.my-class');
    });
});

describe('taking the figures away', function () {
    it('downloads each page as Excel or PDF with the screen\'s filters', function () {
        $this->actingAs($this->head);
        foreach (['attendance', 'fees', 'results', 'people'] as $page) {
            $this->get("http://greenhill.localhost/analytics/{$page}/export?class={$this->p1->id}")->assertOk()->assertDownload();
        }
        $this->get('http://greenhill.localhost/analytics/attendance/export?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('http://greenhill.localhost/analytics/nothing/export')->assertNotFound();
    });

    it('prints the term at a glance on one page', function () {
        $this->actingAs($this->head)->get('http://greenhill.localhost/analytics/term.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $html = view('pdf.term-at-a-glance', [
            'school' => $this->school, 'logo' => null, 'term' => $this->term->load('academicYear'),
            'o' => app(SchoolOverview::class)->handle($this->term), 'fees' => null,
            'classes' => app(AttendanceFigures::class)->byStream($this->term),
            'results' => app(ResultFigures::class)->handle($this->term),
            'people' => app(PeopleFigures::class)->handle($this->term), 'printedAt' => now(),
        ])->render();
        expect($html)->toContain('Term at a glance')->toContain('Pupils on roll')->toContain('Attendance by class')->not->toContain('Fees: bills paid');
    });

    it('keeps fee figures from staff without finance', function () {
        $admin = staffWith(RoleKey::Administrator);
        $this->actingAs($admin)->get('http://greenhill.localhost/analytics/fees/export')->assertForbidden();
        $this->actingAs($admin)->get('http://greenhill.localhost/analytics/people/export')->assertOk();
        $this->actingAs($this->teacher)->get('http://greenhill.localhost/analytics/term.pdf')->assertForbidden();
    });
});
