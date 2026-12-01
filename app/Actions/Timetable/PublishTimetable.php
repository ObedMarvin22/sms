<?php

namespace App\Actions\Timetable;

use App\Enums\TimetableStatus;
use App\Models\Timetable;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Publishes a term's timetable (step 5): teachers see it under Timetable and on their
 * dashboard, and parents see their children's in the app. Refused while a teacher is in two
 * places at once. Every change after this is logged (PlaceLesson).
 */
class PublishTimetable
{
    public function __construct(private FindClashes $clashes) {}

    public function handle(User $by, Timetable $timetable): Timetable
    {
        SaveBellSchedule::authorize($by);

        if ($timetable->isPublished()) {
            throw ValidationException::withMessages(['timetable' => 'This timetable is already published.']);
        }
        if (! $timetable->lessons()->exists()) {
            throw ValidationException::withMessages(['timetable' => 'Place some lessons before publishing.']);
        }
        $clashes = count($this->clashes->handle($timetable->loadMissing('term')));
        if ($clashes > 0) {
            throw ValidationException::withMessages(['timetable' => trans_choice('Fix the teacher clash first.|Fix the :count teacher clashes first.', $clashes, ['count' => $clashes])]);
        }

        $timetable->forceFill(['status' => TimetableStatus::Published, 'published_at' => now(), 'published_by' => $by->id])->save();

        return $timetable;
    }
}
