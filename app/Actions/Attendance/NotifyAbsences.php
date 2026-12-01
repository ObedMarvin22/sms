<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\GuardianAccess;
use App\Models\AbsenceReport;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Guardian;
use App\Notifications\StudentAbsent;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the guardians of each student marked absent on a register, once per student per day.
 * Guardians with no app access (contact only) are skipped. Safe to run again: records are
 * locked and stamped with absence_notified_at.
 */
class NotifyAbsences
{
    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @return int students whose guardians were notified
     */
    public function handle(AttendanceSession $session): int
    {
        $school = $this->currentSchool->require();

        return DB::transaction(function () use ($session, $school): int {
            $records = AttendanceRecord::with('student')
                ->where('attendance_session_id', $session->id)
                ->where('status', AttendanceStatus::Absent->value)
                ->whereNull('absence_notified_at')
                ->lockForUpdate()
                ->get();

            // A parent who reported the absence already knows (Parent app 2).
            $reported = AbsenceReport::covering($session->date)->whereIn('student_id', $records->pluck('student_id'))->pluck('student_id')->all();

            $notified = 0;
            foreach ($records as $record) {
                if (in_array($record->student_id, $reported, true)) {
                    continue;
                }
                $guardians = Guardian::whereHas('links', fn ($q) => $q->where('student_id', $record->student_id)
                    ->where('access_level', '!=', GuardianAccess::None->value))->get();

                // No one to tell yet: left unstamped, so a guardian added later today still hears.
                if ($guardians->isEmpty()) {
                    continue;
                }

                Notification::send($guardians, new StudentAbsent($record, $session->date, $school));
                $record->forceFill(['absence_notified_at' => now()])->save();
                $notified++;
            }

            return $notified;
        });
    }
}
