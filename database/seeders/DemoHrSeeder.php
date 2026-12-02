<?php

namespace Database\Seeders;

use App\Actions\Hr\LeaveDays;
use App\Actions\Hr\SaveLeaveType;
use App\Enums\LeaveStatus;
use App\Enums\PayMethod;
use App\Enums\StaffDocumentKind;
use App\Enums\StaffKind;
use App\Enums\StaffStatus;
use App\Models\AcademicYear;
use App\Models\ClassTeacherAssignment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\School;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffDocument;
use App\Models\Stream;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * HR for each demo school (Sprint 14): every member of staff gets a kind, department, grade,
 * start date, gender, sample private details (made up, never real numbers) and a way to be paid;
 * two contracts and a licence end soon; the usual leave types; some leave taken, two requests
 * waiting and someone on leave today; and four weeks of sign-ins (today left for the demo user).
 * The same every run; a school that already has sign-ins is left alone.
 */
class DemoHrSeeder extends Seeder
{
    private const FEMALE = ['Ama', 'Abena', 'Akosua', 'Adwoa', 'Afia', 'Efua', 'Esi', 'Akua', 'Araba', 'Yaa', 'Adjoa', 'Afua', 'Nana', 'Comfort', 'Grace', 'Mercy', 'Gifty', 'Joyce'];

    private const BANKS = ['GCB Bank', 'Ecobank Ghana', 'Fidelity Bank', 'Stanbic Bank', 'CalBank', 'Absa Bank Ghana'];

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoHrSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        $year = AcademicYear::current()->first();
        if ($admin === null || $year === null || StaffAttendance::exists()) {
            return;
        }
        $staff = Staff::where('status', StaffStatus::Active->value)->orderBy('id')->get();
        $this->files($school, $staff, $year);
        app(SaveLeaveType::class)->setUpDefaults($admin);
        $this->leave($staff, $year, $admin);
        $marks = $this->signIns($staff);

        $this->command?->info("{$school->name}: HR files for {$staff->count()} staff, {$marks} sign-ins.");
    }

    /**
     * @param  iterable<Staff>  $staff
     */
    private function files(School $school, iterable $staff, AcademicYear $year): void
    {
        $classNames = Stream::with('schoolClass')->get()->mapWithKeys(fn (Stream $st) => [$st->id => $st->schoolClass->name]);
        $classOf = ClassTeacherAssignment::where('academic_year_id', $year->id)->pluck('stream_id', 'staff_id');
        $teaches = TeachingAssignment::where('academic_year_id', $year->id)->get()->groupBy('staff_id')->map(fn ($g) => $g->first()->stream_id);
        $today = CarbonImmutable::today();
        $contracts = 0;

        foreach ($staff as $i => $s) {
            $n = crc32("hr-{$s->id}-{$s->first_name}");
            $class = $classNames->get($classOf->get($s->id) ?? $teaches->get($s->id) ?? 0);
            $department = match (true) {
                $class === null => 'Administration',
                str_starts_with($class, 'Creche') || str_starts_with($class, 'KG') => 'Early years',
                preg_match('/^Primary [1-3]/', $class) === 1 => 'Lower Primary',
                str_starts_with($class, 'Primary') => 'Upper Primary',
                default => 'JHS',
            };
            $kind = match (true) {
                $i % 9 === 4 => StaffKind::Contract,
                $i % 13 === 7 => StaffKind::NationalService,
                default => StaffKind::Permanent,
            };
            $employed = $today->subMonths(3 + $n % 90)->startOfMonth();
            $contractEnds = null;
            if ($kind === StaffKind::Contract) {
                // The first two contracts end within the month, to show the reminders.
                $contractEnds = $contracts++ < 2 ? $today->addDays(12 + 9 * $contracts) : $today->addMonths(6 + $n % 12)->endOfMonth();
            } elseif ($kind === StaffKind::NationalService) {
                $employed = CarbonImmutable::create($today->month >= 9 ? $today->year : $today->year - 1, 9, 1);
                $contractEnds = $employed->addYear()->subDay();
            }
            $female = in_array($s->first_name, self::FEMALE, true);
            $digits = str_pad((string) ($n % 1_000_000_000), 9, '0', STR_PAD_LEFT);
            $s->forceFill([
                'kind' => $kind, 'department' => $department, 'gender' => $s->gender ?? ($female ? 'female' : 'male'),
                'job_title' => $s->job_title ?? ($department === 'Administration' ? 'Administrator' : 'Teacher'),
                'grade' => $kind === StaffKind::NationalService ? 'Service personnel' : ['Teacher', 'Senior Teacher', 'Principal Teacher'][$n % 3],
                'employed_on' => $s->employed_on ?? $employed,
                'probation_ends_on' => $employed->gt($today->subMonths(6)) ? $employed->addMonths(6) : null,
                'contract_ends_on' => $contractEnds,
                'qualifications' => $department === 'Administration' ? null : [['name' => $department === 'Early years' ? 'Diploma in Early Childhood Education' : 'B.Ed. Basic Education', 'institution' => ['University of Education, Winneba', 'University of Cape Coast', 'Wesley College of Education'][$n % 3], 'year' => (string) (2005 + $n % 18)]],
                'date_of_birth' => $s->date_of_birth ?? $today->subYears(25 + $n % 30)->subDays($n % 300)->toDateString(),
                'ghana_card' => $s->ghana_card ?? "GHA-{$digits}-".($n % 10),
                'ssnit_number' => $s->ssnit_number ?? 'C'.str_pad((string) ($n % 1_000_000_000_000), 12, '0', STR_PAD_LEFT),
                'next_of_kin_name' => $s->next_of_kin_name ?? ($female ? 'Kwame ' : 'Akosua ').$s->last_name,
                'next_of_kin_relationship' => $s->next_of_kin_relationship ?? ($female ? 'Husband' : 'Wife'),
                'pay_method' => $s->pay_method ?? ($kind === StaffKind::NationalService ? PayMethod::MobileMoney : PayMethod::Bank),
                'bank_name' => $s->bank_name ?? ($kind === StaffKind::NationalService ? null : self::BANKS[$n % count(self::BANKS)]),
                'bank_account' => $s->bank_account ?? ($kind === StaffKind::NationalService ? null : str_pad((string) ($n % 10_000_000_000_000), 13, '0', STR_PAD_LEFT)),
                'momo_number' => $s->momo_number ?? ($kind === StaffKind::NationalService ? '+23324'.substr($digits, 0, 7) : null),
            ])->save();
        }

        // Two teaching licences: one expiring this month, one next year.
        foreach (collect($staff)->filter(fn (Staff $s) => $s->department !== 'Administration')->take(2)->values() as $i => $s) {
            $path = "staff/{$school->id}/{$s->id}/demo-licence-{$s->id}.pdf";
            Storage::disk('local')->put($path, "%PDF-1.4\n% Demo teaching licence\n%%EOF");
            StaffDocument::create([
                'staff_id' => $s->id, 'kind' => StaffDocumentKind::Licence, 'label' => 'NTC teaching licence', 'path' => $path,
                'original_name' => 'ntc-licence.pdf', 'mime' => 'application/pdf', 'size' => 40,
                'expires_on' => $i === 0 ? $today->addDays(20) : $today->addYears(2),
            ]);
        }
    }

    /**
     * @param  iterable<Staff>  $staff
     */
    private function leave(iterable $staff, AcademicYear $year, User $admin): void
    {
        $annual = LeaveType::where('name', 'Annual leave')->first();
        $sick = LeaveType::where('name', 'Sick leave')->first();
        if ($annual === null || $sick === null) {
            return;
        }
        $today = CarbonImmutable::today();
        $list = collect($staff)->values();
        $add = function (Staff $s, LeaveType $type, CarbonImmutable $from, CarbonImmutable $to, LeaveStatus $status, string $reason) use ($year, $admin): void {
            $days = LeaveDays::count($type, $from, $to);
            if ($days === 0 || $from->lt($year->starts_on)) {
                return;
            }
            $r = LeaveRequest::create(['staff_id' => $s->id, 'leave_type_id' => $type->id, 'academic_year_id' => $year->id,
                'starts_on' => $from, 'ends_on' => $to, 'days' => $days, 'reason' => $reason, 'requested_by' => $s->user_id ?? $admin->id]);
            if ($status !== LeaveStatus::Pending) {
                $r->forceFill(['status' => $status, 'decided_by' => $admin->id, 'decided_at' => $from->subDays(3)])->save();
            }
        };
        foreach ($list as $i => $s) {
            if ($i % 4 === 1) {
                $add($s, $sick, $today->subWeeks(3 + $i % 5)->startOfWeek()->addDays(1), $today->subWeeks(3 + $i % 5)->startOfWeek()->addDays(2), LeaveStatus::Approved, 'Malaria');
            }
            if ($i % 6 === 2) {
                $add($s, $annual, $today->subWeeks(6)->startOfWeek(), $today->subWeeks(6)->startOfWeek()->addDays(2), LeaveStatus::Approved, 'Family funeral');
            }
        }
        if ($list->count() > 6) {
            $add($list[5], $sick, $today, $today->addDay(), LeaveStatus::Approved, 'Fever'); // on leave today
            $add($list[6], $annual, $today->addWeeks(2)->startOfWeek(), $today->addWeeks(2)->startOfWeek()->addDays(4), LeaveStatus::Pending, 'Wedding in Kumasi');
            $add($list[3], $annual, $today->addWeeks(4)->startOfWeek(), $today->addWeeks(4)->startOfWeek()->addDays(1), LeaveStatus::Pending, 'Graduation');
        }
    }

    /**
     * Four weeks of sign-ins on working days, before today; most between 06:50 and 07:30, a few
     * late, nobody on approved leave.
     *
     * @param  iterable<Staff>  $staff
     */
    private function signIns(iterable $staff): int
    {
        $today = CarbonImmutable::today();
        $days = LeaveDays::workingDays($today->subWeeks(4), $today->subDay());
        $leave = LeaveRequest::where('status', LeaveStatus::Approved->value)->get();
        $rows = [];
        foreach ($staff as $s) {
            foreach ($days as $day) {
                $d = CarbonImmutable::parse($day);
                if ($leave->contains(fn (LeaveRequest $r) => $r->staff_id === $s->id && $d->betweenIncluded($r->starts_on, $r->ends_on))) {
                    continue;
                }
                $n = crc32("in-{$s->id}-{$day}");
                if ($n % 40 === 0) {
                    continue; // forgot to sign in
                }
                // Most arrive 06:50–07:24; about one day in 17 someone is late (07:31–08:00).
                $in = $n % 17 === 0 ? $d->setTime(7, 31)->addMinutes($n % 30) : $d->setTime(6, 50)->addMinutes($n % 35);
                $rows[] = [
                    'school_id' => $s->school_id, 'staff_id' => $s->id, 'date' => $day, 'signed_in_at' => $in,
                    'signed_out_at' => $d->setTime(15, 30)->addMinutes($n % 90), 'late' => $in->format('H:i') > '07:30',
                    'created_at' => $in, 'updated_at' => $in,
                ];
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            StaffAttendance::insert($chunk);
        }

        return count($rows);
    }
}
