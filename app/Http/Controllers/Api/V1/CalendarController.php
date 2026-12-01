<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\Term;
use App\Support\Calendar\Ics;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The school calendar in the parent app (Parent app 2): this academic year's terms, holidays,
 * closures and events, and an .ics file to add them (or one of them) to the phone's calendar.
 */
class CalendarController extends ParentController
{
    public function index(): JsonResponse
    {
        [$terms, $events] = $this->year();
        $today = CarbonImmutable::today();

        return response()->json([
            'data' => $events->map(fn (CalendarEvent $e) => [
                'id' => $e->id,
                'title' => $e->title,
                'kind' => $e->kind->value,
                'kind_label' => $e->kind->label(),
                'starts_on' => $e->starts_on->toDateString(),
                'ends_on' => $e->ends_on->toDateString(),
                'when' => $e->when(),
                'note' => $e->note,
                'closed' => $e->kind->closesSchool(),
                'past' => $e->ends_on->lt($today),
            ])->values(),
            'terms' => $terms->map(fn (Term $t) => [
                'name' => $t->name,
                'starts_on' => $t->starts_on->toDateString(),
                'ends_on' => $t->ends_on->toDateString(),
                'current' => $t->is_current,
            ])->values(),
        ]);
    }

    public function ics(CurrentSchool $currentSchool, ?int $event = null): Response
    {
        $school = $currentSchool->require();
        $ics = new Ics($school);

        if ($event !== null) {
            $found = CalendarEvent::findOrFail($event);
            $ics->event($found);
            $name = str($found->title)->slug()->append('.ics')->toString();
        } else {
            [$terms, $events] = $this->year();
            $terms->each(fn (Term $t) => $ics->term($t));
            $events->each(fn (CalendarEvent $e) => $ics->event($e));
            $name = str($school->name)->slug()->append('-calendar.ics')->toString();
        }

        return response($ics->render(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    /**
     * @return array{Collection<int, Term>, Collection<int, CalendarEvent>}
     */
    private function year(): array
    {
        $year = AcademicYear::current()->first();
        if ($year === null) {
            return [new Collection, new Collection];
        }

        return [
            Term::where('academic_year_id', $year->id)->orderBy('starts_on')->get(),
            CalendarEvent::whereDate('ends_on', '>=', $year->starts_on)->whereDate('starts_on', '<=', $year->ends_on)
                ->orderBy('starts_on')->orderBy('starts_at')->get(),
        ];
    }
}
