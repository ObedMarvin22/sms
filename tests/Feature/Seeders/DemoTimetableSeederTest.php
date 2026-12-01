<?php

use App\Actions\Timetable\FindClashes;
use App\Models\PeriodTarget;
use App\Models\Programme;
use App\Models\School;
use App\Models\Stream;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoTimetableSeeder;

/*
| Sprint 10: each demo school has a full, published timetable with no clashes, made once.
*/

it('gives both demo schools a complete published timetable with no clashes, once', function () {
    $this->travelTo('2026-10-28 09:00:00');
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoTimetableSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () {
            $timetable = Timetable::with('term')->where('term_id', Term::current()->value('id'))->sole();

            expect($timetable->isPublished())->toBeTrue()
                ->and(app(FindClashes::class)->handle($timetable))->toBe([]);

            // No SHS programme has two of its subjects in one period: a student is in one lesson at a time.
            foreach (Stream::whereHas('schoolClass', fn ($q) => $q->where('level', 'shs'))->get() as $stream) {
                foreach (Programme::with('subjects')->get() as $programme) {
                    $cells = TimetableLesson::where('stream_id', $stream->id)->whereIn('subject_id', $programme->subjects->modelKeys())
                        ->get()->countBy(fn ($l) => "{$l->weekday}-{$l->bell_period_id}");
                    expect($cells->max() ?? 1)->toBe(1, "{$programme->name} in {$stream->full_name}");
                }
            }

            // Every subject gets all its periods a week.
            foreach (Stream::all() as $stream) {
                foreach (PeriodTarget::where('school_class_id', $stream->school_class_id)->where('periods', '>', 0)->get() as $target) {
                    expect(TimetableLesson::where(['stream_id' => $stream->id, 'subject_id' => $target->subject_id])->count())->toBe($target->periods);
                }
            }
        });
    }

    $before = TimetableLesson::withoutGlobalScopes()->count(); // every school: a test, not app code
    $this->seed(DemoTimetableSeeder::class);
    expect(TimetableLesson::withoutGlobalScopes()->count())->toBe($before);
});
