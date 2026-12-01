<?php

use App\Enums\ApplicationStatus;
use App\Models\AdmissionApplication;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAdmissionsSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 11: each demo school has applications at every stage and a place ready to admit, once.
*/

it('gives both demo schools applications at every stage and a place to admit, once', function () {
    Storage::fake('local');
    $this->travelTo('2026-10-28 09:00:00');
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoAdmissionsSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () use ($school) {
            $statuses = AdmissionApplication::pluck('status')->map->value->unique()->sort()->values()->all();

            expect($statuses)->toBe(['accepted', 'declined', 'invited', 'offered', 'submitted', 'waitlisted'])
                ->and(AdmissionApplication::whereNotNull('fee_paid_at')->count())->toBeGreaterThan(5)
                ->and(AdmissionApplication::where('status', ApplicationStatus::Accepted)->whereHas('intake', fn ($q) => $q->where('entry_year', '2026/2027'))->count())->toBe(1)
                ->and(AdmissionApplication::with('documents')->first()->documents)->not->toBeEmpty();

            $demo = AdmissionApplication::orderBy('id')->first();
            $this->get("http://{$school->subdomain}.localhost/apply/{$demo->reference}?key=".DemoAdmissionsSeeder::DEMO_KEY)->assertOk();
        });
    }

    $before = AdmissionApplication::withoutGlobalScopes()->count(); // every school: a test, not app code
    $this->seed(DemoAdmissionsSeeder::class);
    expect(AdmissionApplication::withoutGlobalScopes()->count())->toBe($before);
});
