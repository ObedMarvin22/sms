<?php

use App\Actions\Reports\FinanceDashboard;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\School;
use App\Models\Student;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoFeesSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 9 step 8: a full term of fees so the finance reports have something to show.
*/

it('bills the whole demo school and records weeks of payments, once', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoFeesSeeder::class);

    $greenhill = School::where('subdomain', 'greenhill')->sole();
    $counts = fn () => app(CurrentSchool::class)->runFor($greenhill, fn () => [Bill::count(), Payment::count()]);
    $before = $counts();

    app(CurrentSchool::class)->runFor($greenhill, function () {
        $billable = Student::whereHas('currentEnrolment')->count();
        $paid = Payment::whereNull('reversed_at')->get();

        expect(Bill::count())->toBe($billable)
            ->and($paid->count())->toBeGreaterThan(intdiv($billable, 3))
            ->and($paid->pluck('method')->map->value->unique()->sort()->values()->all())->toBe(['bank', 'cash', 'momo'])
            ->and($paid->pluck('paid_on')->map->toDateString()->unique()->count())->toBeGreaterThan(10)
            ->and(Payment::whereNotNull('reversed_at')->count())->toBe(1);

        $d = app(FinanceDashboard::class)->handle();
        expect($d['term']->pesewas)->toBeGreaterThan(0)
            ->and($d['debtors'])->toBeGreaterThan(0)
            ->and(collect($d['weeks'])->filter(fn ($w) => $w['total']->pesewas > 0)->count())->toBeGreaterThan(3);
    });

    $this->seed(DemoFeesSeeder::class);
    expect($counts())->toBe($before);
});
