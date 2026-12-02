<?php

use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Analytics\FeeFigures;
use App\Actions\Analytics\PeopleFigures;
use App\Actions\Analytics\ResultFigures;
use App\Actions\Analytics\SchoolOverview;
use App\Enums\RoleKey;
use App\Livewire\Analytics\Overview;
use App\Models\AttendanceRecord;
use App\Models\Enrolment;
use App\Models\LedgerEntry;
use App\Models\School;
use App\Models\Term;
use App\Models\TermResult;
use App\Models\User;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAttendanceSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 13 (analytics) step 7: the two demo schools (about 600 pupils each) with a term of
| registers. No figure includes the other school, and the overview is quick.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo('2026-11-25 09:00:00'); // a Wednesday, eleven weeks into the first term
    $this->seed(DatabaseSeeder::class); // skips the slowest seeders under tests
    $this->seed(DemoAttendanceSeeder::class);
    $this->greenhill = School::where('subdomain', 'greenhill')->sole();
    $this->hillview = School::where('subdomain', 'hillview')->sole();
});

it('seeds a term of registers once, with pupils often away and a class that missed some days', function () {
    $before = AttendanceRecord::withoutGlobalScopes()->count(); // both schools: a test, not app code
    $this->seed(DemoAttendanceSeeder::class);

    app(CurrentSchool::class)->runFor($this->greenhill, function () {
        $term = Term::current()->sole();
        $f = app(AttendanceFigures::class);
        $rate = $f->totals($term->starts_on, CarbonImmutable::yesterday())['rate'];
        $below = array_filter($f->byPupil($term), fn ($p) => $p['rate'] < 90);
        $missing = array_filter($f->byStream($term), fn ($s) => $s['missing'] > 0);

        expect($rate)->toBeGreaterThan(90.0)->toBeLessThan(97.0)
            ->and(count($below))->toBeGreaterThan(0)->toBeLessThan(count($f->byPupil($term)) / 10) // the few often away
            ->and($missing)->toHaveCount(1);
    });
    expect(AttendanceRecord::withoutGlobalScopes()->count())->toBe($before);
});

it('never counts the other school', function () {
    foreach ([$this->greenhill, $this->hillview] as $school) {
        app(CurrentSchool::class)->runFor($school, function () use ($school) {
            $term = Term::current()->sole();
            $o = app(SchoolOverview::class)->handle($term);
            $people = app(PeopleFigures::class)->handle($term);
            $fees = app(FeeFigures::class)->handle($term);
            $att = app(AttendanceFigures::class)->totals($term->starts_on, CarbonImmutable::today());

            // Counted straight from this school's rows (tests may look across schools; app code may not).
            $own = fn (string $model) => $model::withoutGlobalScopes()->where('school_id', $school->id);
            $pupils = $own(Enrolment::class)->whereDate('starts_on', '<=', today())
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))->distinct()->count('student_id');

            expect($o['pupils']['now'])->toBe($pupils)
                ->and($people['totals']['girls'] + $people['totals']['boys'] + $people['totals']['unknown'])->toBe($pupils)
                ->and($att['total'])->toBe($own(AttendanceRecord::class)->count())
                ->and($fees['owing'])->toBe((int) $own(LedgerEntry::class)->groupBy('student_id')->havingRaw('SUM(amount) > 0')
                ->selectRaw('SUM(amount) AS b')->get()->sum('b'))
                ->and(app(ResultFigures::class)->handle($term)['count'])->toBe($own(TermResult::class)->where('term_id', $term->id)->whereNotNull('total')->count());
        });
    }
    expect(AttendanceRecord::withoutGlobalScopes()->where('school_id', $this->greenhill->id)->count())
        ->not->toBe(AttendanceRecord::withoutGlobalScopes()->count());
});

it('loads the overview in under a second for a 600-pupil school, worked out or cached', function () {
    $this->onSchool($this->greenhill);
    app(CurrentSchool::class)->set($this->greenhill);
    $head = User::where('school_id', $this->greenhill->id)->get()->first(fn (User $u) => $u->hasRole(RoleKey::Headteacher->value) || $u->hasRole(RoleKey::Proprietor->value));
    AnalyticsCache::flush($this->greenhill->id);

    $time = function () use ($head): float {
        $start = microtime(true);
        Livewire::withoutLazyLoading()->actingAs($head)->test(Overview::class)->assertSee('Pupils on roll');

        return microtime(true) - $start;
    };
    $fresh = $time();
    app()->forgetInstance(AnalyticsCache::class);
    $cached = $time();

    expect($fresh)->toBeLessThan(1.0)->and($cached)->toBeLessThan(0.5);
});
