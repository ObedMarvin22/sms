<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Attendance\AttendanceRules;
use App\Actions\Attendance\ReportAbsence;
use App\Actions\ParentApp\FindParentChild;
use App\Enums\AbsenceReason;
use App\Models\AbsenceReport;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telling the school a child will be away (Parent app 2): the family's reports from the last
 * month and ahead, reporting, and cancelling one that has not started.
 */
class AbsenceReportsController extends ParentController
{
    public function index(Request $request, CurrentSchool $currentSchool): JsonResponse
    {
        $guardian = $this->guardian($request);
        $childIds = FindParentChild::visibleLinks($guardian)->pluck('student_id');
        $today = CarbonImmutable::today();

        $reports = AbsenceReport::with(['student', 'guardian'])->whereIn('student_id', $childIds)
            ->whereDate('ends_on', '>=', $today->subDays(30))->orderByDesc('starts_on')->limit(30)->get();

        $school = $currentSchool->require();

        return response()->json([
            'data' => $reports->map(fn (AbsenceReport $r) => [
                'id' => $r->id,
                'child' => ['id' => $r->student_id, 'name' => $r->student->first_name],
                'starts_on' => $r->starts_on->toDateString(),
                'ends_on' => $r->ends_on->toDateString(),
                'when' => ReportAbsence::span($r->starts_on, $r->ends_on),
                'reason' => $r->reason->value,
                'reason_label' => $r->reason->label(),
                'note' => $r->note,
                'reported_by' => $r->guardian->name,
                'cancelled' => $r->cancelled_at !== null,
                'can_cancel' => $r->cancelled_at === null && $r->starts_on->gt($today),
            ])->values(),
            'reasons' => array_map(fn (AbsenceReason $r) => ['value' => $r->value, 'label' => $r->label()], AbsenceReason::cases()),
            // Today can be chosen only until the register locks.
            'earliest' => (AttendanceRules::isLocked($school, $today) ? $today->addDay() : $today)->toDateString(),
            'lock_time' => AttendanceRules::lockTime($school),
        ]);
    }

    public function store(Request $request, ReportAbsence $reportAbsence): JsonResponse
    {
        $report = $reportAbsence->handle($this->guardian($request), [
            'student_id' => $request->integer('student_id'),
            'starts_on' => (string) $request->input('starts_on', ''),
            'ends_on' => (string) $request->input('ends_on', ''),
            'reason' => (string) $request->input('reason', ''),
            'note' => (string) $request->input('note', ''),
        ]);

        return response()->json(['data' => ['id' => $report->id, 'when' => ReportAbsence::span($report->starts_on, $report->ends_on)]], 201);
    }

    public function destroy(Request $request, int $report, ReportAbsence $reportAbsence): JsonResponse
    {
        $guardian = $this->guardian($request);
        $found = AbsenceReport::whereIn('student_id', FindParentChild::visibleLinks($guardian)->pluck('student_id'))->findOrFail($report);
        $reportAbsence->cancel($guardian, $found);

        return response()->json(['data' => ['cancelled' => true]]);
    }
}
