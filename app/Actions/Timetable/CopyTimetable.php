<?php

namespace App\Actions\Timetable;

use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Copy last term's timetable" (step 3): every lesson of an earlier timetable into an empty
 * one. Teachers come from this year's teaching assignments, so check the clashes afterwards.
 */
class CopyTimetable
{
    public function handle(User $by, Timetable $from, Timetable $to): int
    {
        SaveBellSchedule::authorize($by);
        if ($from->is($to)) {
            throw ValidationException::withMessages(['from' => 'Choose another term to copy from.']);
        }
        if ($to->lessons()->exists()) {
            throw ValidationException::withMessages(['from' => "{$to->term->name} already has lessons. Clear them first to copy another term."]);
        }

        return DB::transaction(function () use ($from, $to): int {
            $now = now();
            $rows = $from->lessons()->get()->map(fn (TimetableLesson $l) => [
                'school_id' => $to->school_id, 'timetable_id' => $to->id, 'stream_id' => $l->stream_id, 'bell_period_id' => $l->bell_period_id,
                'weekday' => $l->weekday, 'subject_id' => $l->subject_id, 'venue' => $l->venue, 'created_at' => $now, 'updated_at' => $now,
            ])->all();
            foreach (array_chunk($rows, 500) as $chunk) {
                TimetableLesson::insert($chunk);
            }

            activity('timetable')->performedOn($to)->event('copied')->withProperties(['from_timetable_id' => $from->id, 'lessons' => count($rows)])->log('timetable copied');

            return count($rows);
        });
    }
}
