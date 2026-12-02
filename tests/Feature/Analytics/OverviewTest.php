<?php

require_once __DIR__.'/../Reports/helpers.php';
require_once __DIR__.'/../Attendance/helpers.php';

use App\Actions\Analytics\SchoolOverview;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Actions\Roles\SeedDefaultRoles;
use App\Actions\Students\AdmitStudent;
use App\Enums\RoleKey;
use App\Livewire\Analytics\Overview;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 13 (analytics) step 2: the overview on the dashboard. Now is Wednesday 28 Oct 2026, in
| the first term (8 Sep – 18 Dec).
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool();
    $this->onSchool($this->school);
    $this->head = staffWith(RoleKey::Headteacher);
    $this->bursar = staffWith(RoleKey::Bursar);
    $this->stream = SchoolClass::where('name', 'Primary 1')->sole()->streams()->sole();
    $this->teacher = classTeacherOf($this->stream);
    reportFees($this->p1, ['Tuition' => '1000']);
    $this->ama = feeStudent('Ama');
    $this->kofi = feeStudent('Kofi');
    $this->esi = feeStudent('Esi');
    $this->yaw = feeStudent('Yaw');
});

function analyticsOverview(): array
{
    return app(SchoolOverview::class)->handle(Term::current()->sole());
}

it('counts pupils on roll, and who joined and left this term', function () {
    app(AdmitStudent::class)->handle(['first_name' => 'Kwame', 'last_name' => 'Boateng', 'stream_id' => $this->stream->id, 'admitted_on' => '2026-10-05']);

    // The four admitted on the first day were there from the start; Kwame joined during the term.
    expect(analyticsOverview()['pupils'])->toBe(['now' => 5, 'atStart' => 4, 'joined' => 1, 'left' => 0]);
});

it('counts attendance the way the registers do: present or late, over every mark', function () {
    register($this->head, $this->stream, [$this->kofi->id => 'absent', $this->esi->id => 'late'], '2026-10-27', 'Entered from the paper register');
    register($this->teacher, $this->stream, [$this->kofi->id => 'absent', $this->esi->id => 'excused', $this->yaw->id => 'absent'], '2026-10-28');
    register($this->head, $this->stream, [], '2026-10-14', 'Entered from the paper register'); // two weeks before; the week between has no register

    $a = analyticsOverview()['attendance'];
    $weeks = collect($a['weeks'])->keyBy('start');

    expect($a['today'])->toBe(25.0) // 1 of 4 today
        ->and($a['todayMarked'])->toBe(4)
        ->and($a['term'])->toBe(66.7) // 8 of 12
        ->and($weeks['2026-10-12']['rate'])->toBe(100.0)
        ->and($weeks['2026-10-19']['rate'])->toBeNull() // no register: blank, not zero
        ->and($weeks['2026-10-26']['rate'])->toBe(50.0)
        ->and($a['missing'])->toBe(0);
});

it('notices a class with no register today', function () {
    expect(analyticsOverview()['attendance']['missing'])->toBe(1);
});

it('takes fee figures from the finance reports, so they always agree', function () {
    reportBill($this->ama);
    reportBill($this->kofi);
    reportPay($this->bursar, $this->ama, '1000.00');
    reportPay($this->bursar, $this->kofi, '250.00', 'cash', '2026-10-20');

    $f = app(SchoolOverview::class)->fees(Term::current()->sole());
    $collections = app(CollectionsReport::class)->handle('2026-09-08', '2026-10-28');
    $debtors = app(DebtorsReport::class)->handle();

    expect($f['collected'])->toBe($collections['total']->pesewas)->toBe(125000)
        ->and($f['owing'])->toBe($debtors['owing']->pesewas)->toBe(75000)
        ->and($f['debtors'])->toBe(1)
        ->and($f['rate'])->toBe(62.5)
        ->and(array_sum(array_column($f['weeks'], 'total')))->toBe(125000);
});

describe('on the dashboard', function () {
    it('shows heads the whole school, and keeps the finance summary for the bursar', function () {
        $this->actingAs($this->head)->get('http://greenhill.localhost/dashboard')->assertOk()->assertSee('analytics.overview')->assertDontSee('finance-summary');
        $this->actingAs($this->bursar)->get('http://greenhill.localhost/dashboard')->assertOk()->assertSee('finance-summary')->assertDontSee('analytics.overview');
        $this->actingAs($this->teacher)->get('http://greenhill.localhost/dashboard')->assertOk()->assertDontSee('analytics.overview');

        Livewire::withoutLazyLoading()->actingAs($this->teacher)->test(Overview::class)->assertForbidden();
    });

    it('shows the cards, with fees only to staff who can see finance', function () {
        Livewire::withoutLazyLoading()->actingAs($this->head)->test(Overview::class)
            ->assertSee('Pupils on roll')->assertSee('Attendance today')->assertSee('Fees collected this term')->assertSee('Owed now')
            ->assertSee('1 class has no register yet today');

        $admin = staffWith(RoleKey::Administrator);
        Livewire::withoutLazyLoading()->actingAs($admin)->test(Overview::class)
            ->assertSee('Pupils on roll')->assertDontSee('Fees collected this term')->assertDontSee('Owed now');
    });

    it('keeps figures for ten minutes until refreshed, and refreshes at once when data changes', function () {
        $page = Livewire::withoutLazyLoading()->actingAs($this->head)->test(Overview::class)->assertSee('Updated 09:00');

        $this->travel(3)->minutes();
        app()->forgetInstance(AnalyticsCache::class); // a new request
        register($this->teacher, $this->stream, [$this->kofi->id => 'absent']);

        $page->call('$refresh')->assertSee('75.0%')->assertSee('Updated 09:03');
    });

    it('says what to do when there is no term', function () {
        $new = School::factory()->active()->create(['subdomain' => 'newschool']);
        app(SeedDefaultRoles::class)->handle($new);
        $this->onSchool($new);
        app(CurrentSchool::class)->set($new);
        $head = staffWith(RoleKey::Headteacher);

        Livewire::withoutLazyLoading()->actingAs($head)->test(Overview::class)->assertSee('No term yet');
    });

    it('says so, and keeps the page, when the figures fail', function () {
        $this->mock(SchoolOverview::class)->shouldReceive('handle')->andThrow(new RuntimeException('database went away'));

        Livewire::withoutLazyLoading()->actingAs($this->head)->test(Overview::class)
            ->assertSee('The figures could not be worked out')->assertSee('Try again');
    });
});
