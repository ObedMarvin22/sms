<?php

use App\Actions\Hr\HrFigures;
use App\Models\LeaveType;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoHrSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 14: each demo school has staff files, leave types, a licence expiring soon and four weeks
| of sign-ins, once.
*/

it('gives both demo schools HR data, once', function () {
    Storage::fake('local');
    $this->travelTo('2026-10-28 09:00:00');
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoHrSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () {
            $staff = Staff::all();

            expect(LeaveType::count())->toBe(6)
                ->and($staff->every(fn (Staff $s) => $s->department !== null && $s->gender !== null && $s->ghana_card !== null))->toBeTrue()
                ->and(StaffAttendance::count())->toBeGreaterThan(10)
                ->and(StaffAttendance::whereDate('date', today())->count())->toBe(0) // today is left for the demo user
                ->and(collect(app(HrFigures::class)->comingUp(30))->pluck('what'))->toContain('NTC teaching licence expires');
        });
    }

    $before = StaffAttendance::withoutGlobalScopes()->count(); // both schools: a test, not app code
    $this->seed(DemoHrSeeder::class);
    expect(StaffAttendance::withoutGlobalScopes()->count())->toBe($before);
});
