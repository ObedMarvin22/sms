<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ParentApp\FindParentChild;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Support\Timetable\StreamWeek;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A child's week from this term's published timetable (Sprint 10, step 5). An SHS child sees
 * the core subjects and their own programme's electives, not the other electives in a block.
 * Any guardian who can see the child in the app may.
 */
class ChildTimetableController extends ParentController
{
    public function __invoke(Request $request, int $student, FindParentChild $find): JsonResponse
    {
        $child = $find->handle($this->guardian($request), $student)->student;
        $enrolment = $child->currentEnrolment()->with(['stream.schoolClass', 'programme.subjects'])->first();
        $term = Term::current()->first();
        $timetable = $term === null ? null : Timetable::with('term')->where('term_id', $term->id)->first();

        if ($enrolment === null || $timetable === null || ! $timetable->isPublished()) {
            return response()->json(['data' => null, 'message' => 'The school has not published this term\'s timetable yet.']);
        }

        $week = StreamWeek::for($timetable, $enrolment->stream);
        // An SHS child takes every whole-class subject and only their programme's electives.
        $own = $enrolment->programme?->subjects->modelKeys();
        $electives = TimetableRules::electiveIds();

        $rows = [];
        foreach ($week->rows as $row) {
            $days = [];
            if ($row->kind === PeriodKind::Lesson) {
                foreach (array_keys(TimetableLesson::DAYS) as $day) {
                    $lessons = array_values(array_filter($week->cells[$day][$row->id] ?? [], fn (array $l) => $own === null || ! in_array($l['subject']->id, $electives, true) || in_array($l['subject']->id, $own, true)));
                    $days[$day] = array_map(fn (array $l) => [
                        'subject' => $l['subject']->name,
                        'teacher' => $l['teacher']?->full_name,
                        'venue' => $l['venue'],
                    ], $lessons);
                }
            }
            $rows[] = [
                'label' => $row->label,
                'kind' => $row->kind->value,
                'starts_at' => substr($row->starts_at, 0, 5),
                'ends_at' => substr($row->ends_at, 0, 5),
                'days' => $days,
            ];
        }

        return response()->json(['data' => [
            'term' => $timetable->term->name,
            'class' => $enrolment->stream->full_name,
            'programme' => $enrolment->programme?->name,
            'rows' => $rows,
        ]]);
    }
}
