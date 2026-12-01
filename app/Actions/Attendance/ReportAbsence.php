<?php

namespace App\Actions\Attendance;

use App\Actions\ParentApp\FindParentChild;
use App\Actions\Students\Enrolments;
use App\Enums\AbsenceReason;
use App\Enums\AttendanceStatus;
use App\Models\AbsenceReport;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Guardian;
use App\Models\Student;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A parent tells the school their child will be away (Parent app 2): today until the register
 * locks, or school days ahead. Any guardian who can see the child in the app may. The register
 * then shows the child as excused, so no absence notice goes out.
 *
 * If today's register was already taken with the child absent (and the notice has not gone),
 * the mark becomes excused at once, and the change is logged.
 */
class ReportAbsence
{
    /** The longest one report may cover, in days, and how far ahead it may start. */
    public const MAX_DAYS = 14;

    public const MAX_AHEAD_DAYS = 30;

    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @param  array{student_id?: int, starts_on?: string, ends_on?: string, reason?: string, note?: string|null}  $input
     */
    public function handle(Guardian $guardian, array $input): AbsenceReport
    {
        $student = app(FindParentChild::class)->handle($guardian, (int) ($input['student_id'] ?? 0))->student;
        $stream = $student->currentEnrolment->stream
            ?? throw ValidationException::withMessages(['student_id' => "{$student->first_name} is not in a class at the moment."]);

        [$from, $to] = $this->dates((string) ($input['starts_on'] ?? ''), (string) ($input['ends_on'] ?? ''));
        $reason = AbsenceReason::tryFrom((string) ($input['reason'] ?? '')) ?? throw ValidationException::withMessages(['reason' => 'Choose why your child will be away.']);
        $note = trim((string) ($input['note'] ?? ''));
        if (mb_strlen($note) > 200) {
            throw ValidationException::withMessages(['note' => 'Keep the note under 200 characters.']);
        }

        return DB::transaction(function () use ($guardian, $student, $stream, $from, $to, $reason, $note): AbsenceReport {
            Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            $overlap = AbsenceReport::where('student_id', $student->id)->whereNull('cancelled_at')
                ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->first();
            if ($overlap !== null) {
                throw ValidationException::withMessages(['starts_on' => "You already told the school {$student->first_name} is away ".self::span($overlap->starts_on, $overlap->ends_on).'. Cancel that first to change it.']);
            }

            $report = AbsenceReport::create([
                'student_id' => $student->id, 'guardian_id' => $guardian->id,
                'starts_on' => $from, 'ends_on' => $to, 'reason' => $reason, 'note' => $note === '' ? null : $note,
            ]);

            $this->excuseToday($report, $stream->id);

            return $report;
        });
    }

    /**
     * A report can be cancelled until its first day.
     */
    public function cancel(Guardian $guardian, AbsenceReport $report): void
    {
        app(FindParentChild::class)->handle($guardian, $report->student_id);

        if ($report->cancelled_at !== null) {
            throw ValidationException::withMessages(['report' => 'This is already cancelled.']);
        }
        if ($report->starts_on->lte(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['report' => 'This has already started. Message the class teacher if your child is back.']);
        }

        $report->forceFill(['cancelled_at' => now()])->save();
    }

    /**
     * "today", "Mon 8 Dec" or "Mon 8 Dec to Wed 10 Dec".
     */
    public static function span(CarbonImmutable $from, CarbonImmutable $to): string
    {
        $day = fn (CarbonImmutable $d) => $d->isToday() ? 'today' : $d->format('D j M');

        return $from->equalTo($to) ? $day($from) : $day($from).' to '.$day($to);
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function dates(string $starts, string $ends): array
    {
        $today = CarbonImmutable::today();
        $from = Enrolments::date($starts, 'starts_on');
        $to = $ends === '' ? $from : Enrolments::date($ends, 'ends_on');

        if ($from->lt($today)) {
            throw ValidationException::withMessages(['starts_on' => 'Choose today or a later day. For a day already past, message the class teacher.']);
        }
        if ($from->isToday() && AttendanceRules::isLocked($this->currentSchool->require(), $today)) {
            $at = AttendanceRules::lockTime($this->currentSchool->require());
            throw ValidationException::withMessages(['starts_on' => "Today's register closed at {$at}. Message the class teacher instead."]);
        }
        if ($from->gt($today->addDays(self::MAX_AHEAD_DAYS))) {
            throw ValidationException::withMessages(['starts_on' => 'You can report up to '.self::MAX_AHEAD_DAYS.' days ahead.']);
        }
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['ends_on' => 'The last day cannot be before the first.']);
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => 'One report covers up to '.self::MAX_DAYS.' days. For a longer absence, talk to the school.']);
        }

        $schoolDay = false;
        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $schoolDay = $schoolDay || AttendanceRules::isSchoolDay($day);
        }
        if (! $schoolDay) {
            throw ValidationException::withMessages(['starts_on' => 'There is no school on '.($from->equalTo($to) ? 'that day' : 'those days').'.']);
        }

        return [$from, $to];
    }

    /**
     * Today's register already taken with the child absent and no notice sent: make it excused.
     */
    private function excuseToday(AbsenceReport $report, int $streamId): void
    {
        $today = CarbonImmutable::today();
        if ($report->starts_on->gt($today)) {
            return;
        }

        $session = AttendanceSession::where('stream_id', $streamId)->whereDate('date', $today)->first();
        $record = $session === null ? null : AttendanceRecord::where(['attendance_session_id' => $session->id, 'student_id' => $report->student_id])
            ->where('status', AttendanceStatus::Absent->value)->whereNull('absence_notified_at')->lockForUpdate()->first();
        if ($record === null) {
            return;
        }

        $record->update(['status' => AttendanceStatus::Excused, 'note' => $report->registerNote()]);
        activity('attendance')->performedOn($record)->event('parent_reported')
            ->withProperties(['date' => $today->toDateString(), 'student_id' => $report->student_id, 'old' => AttendanceStatus::Absent->value, 'new' => AttendanceStatus::Excused->value, 'absence_report_id' => $report->id])
            ->log('marked excused: absence reported by parent');
    }
}
