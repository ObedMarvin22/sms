<?php

namespace App\Http\Controllers;

use App\Actions\Meetings\MeetingRules;
use App\Actions\Timetable\TimetableAccess;
use App\Models\PtaMeeting;
use App\Models\User;
use App\Support\Meetings\MeetingDay;
use App\Support\Pdf\SchoolLogo;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The printed list for a PTA meeting (Sprint 12, step 4): one A4 page per teacher, slot by
 * slot, with a box to tick each family. A teacher prints their own; staff who manage settings
 * print any teacher's, or every teacher's.
 */
class MeetingDayPdfController extends Controller
{
    public function __invoke(Request $request, int $meeting, CurrentSchool $currentSchool): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $found = PtaMeeting::findOrFail($meeting);
        $teachers = MeetingRules::teachers($found);
        $manage = TimetableAccess::canManage($user);
        $me = TimetableAccess::staffFor($user);

        $wanted = $request->integer('teacher');
        if (! $manage) {
            abort_unless($me !== null && $teachers->has($me->id), 403);
            $wanted = $me->id;
        }
        $list = $wanted > 0 ? $teachers->only([$wanted]) : $teachers;
        abort_if($list->isEmpty(), 404);

        $pages = $list->map(fn (array $t) => [
            'staff' => $t['staff'], 'location' => MeetingDay::setting($found, $t['staff'])?->location, 'rows' => MeetingDay::rows($found, $t['staff']),
        ])->values()->all();
        $school = $currentSchool->require();
        $name = $wanted > 0 ? "{$found->title} {$list->first()['staff']->full_name}" : "{$found->title} every teacher";

        return Pdf::loadView('pdf.meeting-day', [
            'school' => $school, 'logo' => SchoolLogo::dataUri($school->logo_path), 'meeting' => $found, 'pages' => $pages,
        ])->setPaper('a4')->download(str($name)->slug().'.pdf');
    }
}
