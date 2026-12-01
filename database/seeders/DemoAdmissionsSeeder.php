<?php

namespace Database\Seeders;

use App\Actions\Admissions\ApplicationFee;
use App\Actions\Admissions\ChangeApplicationStatus;
use App\Actions\Admissions\RespondToApplication;
use App\Actions\Admissions\SaveIntake;
use App\Enums\ApplicationStatus as S;
use App\Enums\PermissionKey;
use App\Enums\SchoolLevel;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionIntake;
use App\Models\Programme;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Files\PrivateFile;
use App\Support\Students\AdmissionNumberFormat;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Online admissions for each demo school (Sprint 11): next September's entry classes open with
 * applications at every stage (some fees paid at the office), and a mid-year place in Primary 3
 * already accepted, so Admit can be tried. Statuses go through the real actions. One
 * application per school has a fixed demo tracking key; its link is printed.
 *
 * Safe to run again: a school that already has applications is left alone.
 */
class DemoAdmissionsSeeder extends Seeder
{
    /** The demo tracking key (local and staging only): /apply/<reference>?key=demo-tracking-key */
    public const DEMO_KEY = 'demo-tracking-key';

    private const CHILDREN = [
        ['Ama', 'Boateng', 'female'], ['Kwabena', 'Ofori', 'male'], ['Akua', 'Owusu', 'female'], ['Yaw', 'Darko', 'male'],
        ['Efua', 'Mensah', 'female'], ['Kojo', 'Asante', 'male'], ['Adwoa', 'Quaye', 'female'], ['Kwesi', 'Arthur', 'male'],
        ['Abena', 'Tetteh', 'female'], ['Fiifi', 'Ansah', 'male'], ['Esi', 'Frimpong', 'female'], ['Kofi', 'Agyei', 'male'],
    ];

    private const PARENTS = ['Comfort', 'Grace', 'Patience', 'Mercy', 'Joyce', 'Gifty', 'Emmanuel', 'Isaac', 'Samuel', 'Felicia', 'Doris', 'Kwame'];

    /** The stages the applications are taken to, in order. */
    private const STAGES = [S::Submitted, S::Submitted, S::Submitted, S::Invited, S::Invited, S::Offered, S::Accepted, S::Waitlisted, S::Declined];

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoAdmissionsSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        // Whoever records payments here; the demo schools may have no one in that role.
        $cashier = User::where('school_id', $school->id)->get()->first(fn (User $u) => $u->can(PermissionKey::PaymentsRecord->value));
        $year = AcademicYear::current()->first();
        if ($admin === null || $year === null || AdmissionApplication::exists()) {
            return;
        }
        $random = new Randomizer(new Mt19937(crc32($school->subdomain.'-admissions')));
        $today = CarbonImmutable::today();
        $next = (string) ((int) substr($year->name, 0, 4) + 1).'/'.((int) substr($year->name, 0, 4) + 2);

        $entry = SchoolClass::whereIn('name', ['KG 1', 'Primary 1', 'JHS 1', 'SHS 1'])->orderBy('sequence')->get();
        $first = null;
        foreach ($entry as $class) {
            $intake = app(SaveIntake::class)->handle($admin, [
                'school_class_id' => $class->id, 'entry_year' => $next, 'opens_on' => $today->subWeeks(3)->toDateString(),
                'closes_on' => $today->addMonths(4)->toDateString(), 'places' => '40', 'fee' => $class->level === SchoolLevel::Shs ? '200' : '150',
                'documents' => $class->level === SchoolLevel::Kg ? "Birth certificate\nPassport photo\nWeighing card" : "Birth certificate\nPassport photo\nLast report card",
                'note' => 'Shortlisted children are invited for a short entrance assessment on a Saturday morning.',
            ]);
            foreach (self::STAGES as $i => $stage) {
                $application = $this->application($school, $intake, $random, $i);
                $first ??= $application;
                if ($i % 2 === 0) {
                    $this->paidAtOffice($cashier, $application, $admin);
                }
                $this->takeTo($admin, $application, $stage, $today);
            }
        }

        // A mid-year place this school year, already accepted: try Admit on it.
        $p3 = SchoolClass::where('name', 'Primary 3')->first();
        if ($p3 !== null) {
            $now = app(SaveIntake::class)->handle($admin, [
                'school_class_id' => $p3->id, 'entry_year' => $year->name, 'opens_on' => $today->subWeeks(2)->toDateString(),
                'closes_on' => $today->addWeeks(6)->toDateString(), 'places' => '2', 'documents' => "Birth certificate\nLast report card",
            ]);
            $this->takeTo($admin, $this->application($school, $now, $random, 20), S::Accepted, $today);
        }

        if ($first !== null) {
            $first->forceFill(['tracking_hash' => hash('sha256', self::DEMO_KEY)])->save();
            $this->command?->info("Demo application ({$school->subdomain}): /apply/{$first->reference}?key=".self::DEMO_KEY);
        }
    }

    private function application(School $school, AdmissionIntake $intake, Randomizer $random, int $n): AdmissionApplication
    {
        [$first, $last, $gender] = self::CHILDREN[($n + $intake->id) % count(self::CHILDREN)];
        $age = match ($intake->schoolClass->level) {
            SchoolLevel::Kg => 4, SchoolLevel::Primary => 6 + max(0, (int) preg_replace('/\D/', '', $intake->schoolClass->name) - 1),
            SchoolLevel::Jhs => 12, SchoolLevel::Shs => 15, default => 3,
        };
        $prefix = AdmissionNumberFormat::for($school)->prefix;
        $year = substr($intake->entry_year, 0, 4);
        $count = AdmissionApplication::where('reference', 'like', "{$prefix}-APP-{$year}-%")->count() + 1;
        $submitted = CarbonImmutable::now()->subDays($random->getInt(1, 20))->setTime($random->getInt(7, 20), $random->getInt(0, 59));

        $application = AdmissionApplication::create([
            'admission_intake_id' => $intake->id, 'reference' => sprintf('%s-APP-%s-%04d', $prefix, $year, $count),
            'tracking_hash' => hash('sha256', bin2hex($random->getBytes(20))), 'status' => S::Submitted,
            'first_name' => $first, 'last_name' => $last, 'date_of_birth' => CarbonImmutable::today()->subYears($age)->subDays($random->getInt(0, 300)),
            'gender' => $gender, 'previous_school' => $age > 4 ? 'Bright Future School' : null,
            'programme_id' => $intake->schoolClass->level === SchoolLevel::Shs ? Programme::orderBy('name')->skip($n % 4)->value('id') : null,
            'guardian_name' => self::PARENTS[$n % count(self::PARENTS)].' '.$last, 'relationship' => $n % 3 === 0 ? 'father' : 'mother',
            'phone' => sprintf('+23324%07d', 5_000_000 + $intake->id * 100 + $n), 'fee' => $intake->fee,
            'phone_verified_at' => $submitted, 'submitted_at' => $submitted,
        ]);
        foreach ($intake->documents as $label) {
            $path = "schools/{$school->id}/admissions/demo-{$application->id}-".str($label)->slug().'.pdf';
            Storage::disk(PrivateFile::DISK)->put($path, "%PDF-1.4\n% Demo {$label} for {$first} {$last}\n");
            AdmissionDocument::create(['admission_application_id' => $application->id, 'label' => $label, 'path' => $path,
                'original_name' => str($label)->slug().'.pdf', 'mime' => 'application/pdf', 'size' => 40]);
        }

        return $application;
    }

    /**
     * Half the fees paid in cash at the office, through the real action when someone here records
     * payments. With no such user (the demo has no bursar), the same fields are set directly.
     */
    private function paidAtOffice(?User $cashier, AdmissionApplication $application, User $admin): void
    {
        if ($cashier !== null) {
            app(ApplicationFee::class)->recordAtOffice($cashier, $application, 'cash');

            return;
        }
        $application->forceFill(['fee_paid_at' => $application->submitted_at->addDay(), 'fee_method' => 'cash', 'fee_recorded_by' => $admin->id])->save();
    }

    private function takeTo(User $admin, AdmissionApplication $application, S $stage, CarbonImmutable $today): void
    {
        $change = app(ChangeApplicationStatus::class);
        $saturday = $today->next(CarbonImmutable::SATURDAY)->setTime(9, 0)->format('Y-m-d\TH:i');
        match ($stage) {
            S::Submitted => null,
            S::Invited => $change->handle($admin, $application, S::Invited, ['interview_at' => $saturday, 'note' => 'Please bring the child\'s last report card.']),
            S::Offered => $change->handle($admin, $application, S::Offered),
            S::Accepted => app(RespondToApplication::class)->accept($change->handle($admin, $application, S::Offered)),
            S::Waitlisted => $change->handle($admin, $application, S::Waitlisted, ['note' => 'We expect to know about places in January.']),
            S::Declined => $change->handle($admin, $application, S::Declined),
            default => null,
        };
    }
}
