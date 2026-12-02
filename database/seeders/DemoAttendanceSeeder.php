<?php

namespace Database\Seeders;

use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Attendance\AttendanceRules;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassTeacherAssignment;
use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A term of registers for each demo school (Sprint 13), so the attendance dashboards have
 * something to show: every school day from the start of term to yesterday, for every class.
 * Most pupils come almost every day; about one in 25 is often away (the persistent-absence
 * list); one week dips (the rains); and one class sometimes forgets its register. The same
 * every time it runs (no randomness), and days that already have a register are left alone.
 */
class DemoAttendanceSeeder extends Seeder
{
    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoAttendanceSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $term = Term::current()->first();
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        if ($term === null || $admin === null) {
            return;
        }
        $days = app(AttendanceFigures::class)->schoolDays($term->starts_on, CarbonImmutable::yesterday()->min($term->ends_on));
        if ($days === []) {
            return;
        }
        $rainyWeek = CarbonImmutable::parse($days[0])->startOfWeek()->addWeeks(5)->toDateString();
        $streams = Stream::query()->select('streams.*')->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->orderBy('school_classes.sequence')->orderBy('streams.name')->get();
        $forgetful = $streams->count() > 2 ? $streams[$streams->count() - 2]->id : null; // one upper class misses some days
        $teachers = ClassTeacherAssignment::with('staff')->where('academic_year_id', $term->academic_year_id)->get()->keyBy('stream_id');
        $taken = AttendanceSession::whereIn('date', $days)->get(['stream_id', 'date'])
            ->map(fn (AttendanceSession $s) => "{$s->stream_id}:{$s->date->toDateString()}")->flip();

        // Every 25th pupil by admission number is often away: the same pupils on every seed.
        $oftenAway = Student::orderBy('admission_number')->pluck('id')->filter(fn ($id, $i) => $i % 25 === 7)->flip();
        $records = 0;
        foreach ($streams as $stream) {
            $takenBy = $teachers->get($stream->id)->staff->user_id ?? $admin->id;
            foreach ($days as $day) {
                if (isset($taken["{$stream->id}:{$day}"]) || ($stream->id === $forgetful && crc32("missed-{$day}") % 9 === 0)) {
                    continue;
                }
                $date = CarbonImmutable::parse($day);
                $enrolments = AttendanceRules::enrolmentsOn($stream, $date);
                if ($enrolments->isEmpty()) {
                    continue;
                }
                $session = AttendanceSession::create([
                    'stream_id' => $stream->id, 'academic_year_id' => $term->academic_year_id, 'term_id' => $term->id, 'date' => $day,
                ]);
                $session->forceFill(['taken_by' => $takenBy, 'taken_at' => $date->setTime(8, 20 + crc32("t-{$stream->id}") % 25)])->save();

                $rows = [];
                $rainy = $date->startOfWeek()->toDateString() === $rainyWeek;
                foreach ($enrolments as $enrolment) {
                    $rows[] = [
                        'school_id' => $school->id, 'attendance_session_id' => $session->id, 'enrolment_id' => $enrolment->id,
                        'student_id' => $enrolment->student_id, 'status' => $this->status($enrolment->student_id, $day, $rainy, $oftenAway->has($enrolment->student_id))->value,
                        'created_at' => $session->taken_at, 'updated_at' => $session->taken_at,
                    ];
                }
                foreach (array_chunk($rows, 500) as $chunk) {
                    AttendanceRecord::insert($chunk);
                }
                $records += count($rows);
            }
        }
        AnalyticsCache::flush($school->id); // bulk inserts fire no model events

        $this->command?->info("{$school->name}: {$records} register marks over ".count($days).' school days.');
    }

    /**
     * The same mark every run for a pupil on a day.
     */
    private function status(int $studentId, string $day, bool $rainy, bool $often): AttendanceStatus
    {
        $roll = crc32("{$studentId}-{$day}") % 1000;
        $away = ($often ? 170 : 25) + ($rainy ? 50 : 0);

        return match (true) {
            $roll < $away => AttendanceStatus::Absent,
            $roll < $away + 8 => AttendanceStatus::Excused,
            $roll < $away + 40 => AttendanceStatus::Late,
            default => AttendanceStatus::Present,
        };
    }
}
