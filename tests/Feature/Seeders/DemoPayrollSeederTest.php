<?php

use App\Enums\PayrollStatus;
use App\Enums\RoleKey;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoPayrollSeeder;
use Illuminate\Support\Facades\Storage;

/*
| Sprint 15: each demo school has three paid months of payroll, a proprietor and a bursar login,
| and a correction waiting for this month, once.
*/

it('gives both demo schools three paid months of payroll, once', function () {
    Storage::fake('local');
    $this->travelTo('2026-12-02 09:00:00');
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoPayrollSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () use ($school) {
            $runs = PayrollRun::orderBy('month')->get();

            expect($runs->map(fn ($r) => $r->month->format('Y-m'))->all())->toBe(['2026-09', '2026-10', '2026-11'])
                ->and($runs->every(fn ($r) => $r->status === PayrollStatus::Paid))->toBeTrue()
                ->and($runs->last()->ssnit_paid_on)->toBeNull()->and($runs->first()->ssnit_paid_on)->not->toBeNull()
                ->and(Payslip::where('payroll_run_id', $runs->last()->id)->count())->toBeGreaterThan(0)
                ->and(Payslip::where('net', '<', 0)->count())->toBe(0)
                ->and(PayrollAdjustment::whereNotNull('corrects_payslip_id')->sole()->month->format('Y-m'))->toBe('2026-12')
                ->and(User::where('email', "bursar@{$school->subdomain}.test")->sole()->hasRole(RoleKey::Bursar->value))->toBeTrue()
                ->and(User::where('email', "proprietor@{$school->subdomain}.test")->sole()->hasRole(RoleKey::Proprietor->value))->toBeTrue();
        });
    }

    $before = Payslip::withoutGlobalScopes()->count(); // both schools: a test, not app code
    $this->seed(DemoPayrollSeeder::class);
    expect(Payslip::withoutGlobalScopes()->count())->toBe($before);
});
