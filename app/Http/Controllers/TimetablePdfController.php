<?php

namespace App\Http\Controllers;

use App\Actions\Timetable\TimetableAccess;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use App\Support\Pdf\SchoolLogo;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Timetable\StreamWeek;
use App\Support\Timetable\TeacherWeek;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Printed timetables (step 4): a class's week, a teacher's week, or every class for the staff
 * room, one landscape A4 page each. The same rules as the screen decide who may print which.
 */
class TimetablePdfController extends Controller
{
    public function stream(Request $request, Stream $stream, CurrentSchool $currentSchool): Response
    {
        $user = $this->user($request);
        abort_unless(TimetableAccess::canSeeStream($user, $stream), 403);
        $timetable = $this->timetable($user);

        return $this->pdf($currentSchool, $timetable, ['classes' => [StreamWeek::for($timetable, $stream->load('schoolClass'))], 'streams' => [$stream]], "timetable-{$stream->full_name}");
    }

    public function teacher(Request $request, Staff $staff, CurrentSchool $currentSchool): Response
    {
        $user = $this->user($request);
        abort_unless(TimetableAccess::canSeeTeacher($user, $staff), 403);
        $timetable = $this->timetable($user);

        return $this->pdf($currentSchool, $timetable, ['teachers' => [TeacherWeek::for($timetable, $staff)]], "timetable-{$staff->full_name}");
    }

    public function school(Request $request, CurrentSchool $currentSchool): Response
    {
        $user = $this->user($request);
        abort_unless(TimetableAccess::canManage($user), 403);
        $timetable = $this->timetable($user);

        $streams = Stream::query()->select('streams.*')->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->with('schoolClass')->orderBy('school_classes.sequence')->orderBy('streams.name')->get();
        $weeks = array_values($streams->map(fn (Stream $s) => StreamWeek::for($timetable, $s))->all());

        return $this->pdf($currentSchool, $timetable, ['classes' => $weeks, 'streams' => array_values($streams->all())], 'timetable-whole-school');
    }

    private function timetable(User $user): Timetable
    {
        $term = Term::current()->first();
        $timetable = $term === null ? null : TimetableAccess::timetableFor($user, $term);
        abort_if($timetable === null, 404);

        return $timetable;
    }

    /**
     * @param  array{classes?: list<StreamWeek>, streams?: list<Stream>, teachers?: list<TeacherWeek>}  $pages
     */
    private function pdf(CurrentSchool $currentSchool, Timetable $timetable, array $pages, string $name): Response
    {
        $school = $currentSchool->require();

        return Pdf::loadView('pdf.timetable', [
            'school' => $school, 'logo' => SchoolLogo::dataUri($school->logo_path), 'timetable' => $timetable,
            'classes' => $pages['classes'] ?? [], 'streams' => $pages['streams'] ?? [], 'teachers' => $pages['teachers'] ?? [],
        ])->setPaper('a4', 'landscape')->download(str($name)->slug().'.pdf');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
