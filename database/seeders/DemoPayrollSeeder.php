<?php

namespace Database\Seeders;

use App\Actions\Payroll\PayrollLock;
use App\Actions\Payroll\RunPayroll;
use App\Enums\PayrollStatus;
use App\Enums\RoleKey;
use App\Enums\StaffKind;
use App\Enums\StaffStatus;
use App\Models\ClassTeacherAssignment;
use App\Models\PayItem;
use App\Models\PayrollAdjustment;
use App\Models\PayrollRates;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffLoan;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Payroll for each demo school (Sprint 15): a proprietor and a bursar login (so the payroll
 * screens can be tried), pay details for everyone (basic by grade, a responsibility allowance
 * for class teachers, transport, welfare dues, a salary advance), and the last three months
 * worked out, approved and paid, SSNIT and PAYE paid over except for the latest month, plus a
 * correction waiting for this month. This month is left for the demo user to run. The same every
 * run; a school that has payroll is left alone.
 */
class DemoPayrollSeeder extends Seeder
{
    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoPayrollSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        if (PayrollRun::exists()) {
            return;
        }
        $proprietor = $this->login($school, "proprietor@{$school->subdomain}.test", 'Kwaku Ansah', RoleKey::Proprietor, staff: false);
        $bursar = $this->login($school, "bursar@{$school->subdomain}.test", 'Esther Owusu-Ansah', RoleKey::Bursar, staff: true);

        $today = CarbonImmutable::today();
        $months = [$today->subMonthsNoOverflow(3)->startOfMonth(), $today->subMonthsNoOverflow(2)->startOfMonth(), $today->subMonthNoOverflow()->startOfMonth()];
        $months = array_values(array_filter($months, fn (CarbonImmutable $m) => PayrollRates::for($m) !== null));
        if ($months === []) {
            return;
        }
        $this->payDetails($bursar, $months[0]);

        $count = 0;
        foreach ($months as $i => $month) {
            $run = PayrollRun::create(['month' => $month, 'payroll_rates_id' => PayrollRates::for($month)?->id, 'prepared_by' => $bursar->id]);
            app(RunPayroll::class)->compute($run);
            $last = $i === count($months) - 1;
            $paid = $month->endOfMonth()->subDays(3);
            $run->forceFill([
                'status' => PayrollStatus::Paid, 'submitted_by' => $bursar->id, 'submitted_at' => $paid->subDays(2),
                'approved_by' => $proprietor->id, 'approved_at' => $paid->subDay(), 'paid_on' => $paid, 'paid_by' => $bursar->id,
                'ssnit_paid_on' => $last ? null : $month->addMonthNoOverflow()->setDay(12), 'paye_paid_on' => $last ? null : $month->addMonthNoOverflow()->setDay(13),
            ])->save();
            $count += Payslip::where('payroll_run_id', $run->id)->count();
        }

        // A responsibility allowance missed last month, put right this month.
        $slip = Payslip::where('payroll_run_id', PayrollRun::orderByDesc('month')->value('id'))->orderBy('id')->first();
        if ($slip !== null) {
            PayrollAdjustment::create([
                'staff_id' => $slip->staff_id, 'month' => PayrollLock::lastLocked()?->addMonthNoOverflow() ?? $today->startOfMonth(), 'kind' => 'pay',
                'label' => 'Correction for '.end($months)->format('F Y').': Responsibility allowance', 'amount' => 40000, 'taxable' => true,
                'reason' => 'Allowance missed when the class changed', 'corrects_payslip_id' => $slip->id, 'created_by' => $bursar->id,
            ]);
        }

        $this->command?->info("{$school->name}: ".count($months)." months of payroll, {$count} payslips (proprietor@ and bursar@{$school->subdomain}.test).");
    }

    private function login(School $school, string $email, string $name, RoleKey $role, bool $staff): User
    {
        $user = User::where('school_id', $school->id)->where('email', $email)->first()
            ?? new User(['name' => $name, 'email' => $email, 'password' => DemoSchoolsSeeder::PASSWORD]);
        $user->school_id = $school->id;
        $user->email_verified_at ??= now();
        $user->save();
        if (! $user->hasRole($role->value)) {
            $user->assignRole($role->value);
        }
        if ($staff && ! Staff::where('user_id', $user->id)->exists()) {
            [$first, $last] = explode(' ', $name, 2);
            Staff::create(['first_name' => $first, 'last_name' => $last, 'email' => $email, 'job_title' => 'Bursar', 'employed_on' => '2024-01-08'])
                ->forceFill(['user_id' => $user->id, 'department' => 'Administration', 'gender' => 'female'])->save();
        }

        return $user;
    }

    private function payDetails(User $by, CarbonImmutable $from): void
    {
        $classTeachers = ClassTeacherAssignment::pluck('staff_id')->flip();
        foreach (Staff::where('status', StaffStatus::Active->value)->orderBy('id')->get() as $i => $s) {
            $n = crc32("pay-{$s->id}-{$s->first_name}");
            $basic = match (true) {
                $s->kind === StaffKind::NationalService => 70000,
                $s->kind === StaffKind::Volunteer => 30000,
                str_contains((string) $s->job_title, 'Head') || $s->user?->email === "head@{$this->currentSchool->require()->subdomain}.test" => 750000,
                $s->grade === 'Principal Teacher' => 520000 + ($n % 6) * 10000,
                $s->grade === 'Senior Teacher' => 400000 + ($n % 6) * 10000,
                $s->department === 'Administration' => 320000,
                default => 300000 + ($n % 5) * 10000,
            };
            if ($s->employed_on !== null && $s->employed_on->gt($from->endOfMonth())) {
                $s->forceFill(['employed_on' => $from->subMonths(2)])->save(); // everyone is paid from the first demo month
            }
            $items = [['basic', 'Basic salary', $basic, true]];
            if ($s->kind !== StaffKind::NationalService && $s->kind !== StaffKind::Volunteer) {
                if ($classTeachers->has($s->id)) {
                    $items[] = ['allowance', 'Responsibility allowance', 40000, true];
                }
                $items[] = ['allowance', 'Transport allowance', 25000, false];
                $items[] = ['deduction', 'Staff welfare dues', 3000, false];
            }
            foreach ($items as [$kind, $label, $amount, $taxable]) {
                PayItem::create(['staff_id' => $s->id, 'kind' => $kind, 'label' => $label, 'amount' => $amount, 'taxable' => $taxable, 'starts_on' => $from, 'created_by' => $by->id]);
            }
            if ($i % 7 === 3) {
                StaffLoan::create(['staff_id' => $s->id, 'label' => 'Salary advance', 'principal' => 150000, 'monthly' => 50000, 'starts_on' => $from->addMonth(), 'created_by' => $by->id]);
            }
        }
    }
}
