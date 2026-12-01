<?php

namespace Database\Seeders;

use App\Actions\Staff\AssignClassTeacher;
use App\Actions\Staff\AssignTeacher;
use App\Actions\Staff\CreateStaff;
use App\Actions\Timetable\PublishTimetable;
use App\Actions\Timetable\SaveBellSchedule;
use App\Actions\Timetable\SavePeriodTargets;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PeriodKind;
use App\Enums\SchoolLevel;
use App\Enums\SubjectType;
use App\Models\AcademicYear;
use App\Models\BellPeriod;
use App\Models\ClassTeacherAssignment;
use App\Models\PeriodTarget;
use App\Models\Programme;
use App\Models\ProgrammeSubject;
use App\Models\School;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A published timetable for each demo school (Sprint 10). It sets up the usual school days and
 * periods a week, then gives every subject a teacher: in nursery to primary the class teacher
 * takes most subjects, with one teacher each for French, Computing and PE; in JHS and SHS one
 * teacher per subject. These are staff records without logins.
 *
 * Each class's week is then filled the simple way: each subject's periods spread over the
 * week, never two classes for a teacher at once, SHS electives in blocks (the n-th elective
 * of every programme in the same periods). It is published through the real action, which
 * refuses any clash. Safe to run again: a term that already has lessons is left alone.
 */
class DemoTimetableSeeder extends Seeder
{
    /** Primary subjects taught by a specialist rather than the class teacher. */
    private const SPECIALISTS = ['French', 'Computing', 'Physical Education'];

    /** Electives timetabled per programme in the demo, so the blocks fit the week (core takes 19 of 45). */
    private const ELECTIVES_TAKEN = 3;

    private const FIRST_NAMES = [
        'Abena', 'Kwesi', 'Efua', 'Kofi', 'Akosua', 'Yaw', 'Adwoa', 'Kwabena', 'Esi', 'Kojo', 'Ama', 'Fiifi', 'Afia', 'Nana',
        'Akua', 'Kwame', 'Yaa', 'Ekow', 'Adjoa', 'Kweku', 'Araba', 'Kobina', 'Selasi', 'Edem', 'Mawuli', 'Dela', 'Esinam', 'Naa', 'Nii',
    ];

    private const SURNAMES = [
        'Asante', 'Boateng', 'Mensah', 'Owusu', 'Darko', 'Amponsah', 'Ofori', 'Agyei', 'Quaye', 'Bekoe', 'Sarpong', 'Arthur',
        'Nkansah', 'Osei', 'Frimpong', 'Ansah', 'Gyamfi', 'Eshun', 'Tetteh', 'Badu', 'Quansah', 'Hayford', 'Ampofo', 'Ofosu',
        'Kpodo', 'Agbeko', 'Amedzro', 'Kumah', 'Gbeve', 'Armah', 'Lamptey', 'Akpalu', 'Dogbe', 'Acheampong', 'Antwi',
    ];

    private int $nextName = 0;

    /** @var array<string, list<array{string, string}>> "staffId-weekday" => [start, end] busy times */
    private array $busy = [];

    /** @var array<int, int> staff id => how many classes they teach */
    private array $classesTaught = [];

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoTimetableSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $term = Term::current()->first();
        $year = AcademicYear::current()->first();
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        if ($term === null || $year === null || $admin === null) {
            return;
        }
        $timetable = TimetableRules::forTerm($term)->load('term');
        if ($timetable->lessons()->exists()) {
            return;
        }

        app(SaveBellSchedule::class)->setUpDefaults($admin);
        app(SavePeriodTargets::class)->fillDefaults($admin);
        $this->nextName = 0;
        $this->busy = [];

        $streams = Stream::query()->select('streams.*')->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->with('schoolClass.subjects')->orderBy('school_classes.sequence')->orderBy('streams.name')->get();
        $this->assignTeachers($admin, $year, $streams);

        $teachers = TimetableRules::teachers($year->id, $streams->modelKeys());
        $this->classesTaught = TeachingAssignment::where('academic_year_id', $year->id)->selectRaw('staff_id, COUNT(DISTINCT stream_id) AS n')
            ->groupBy('staff_id')->pluck('n', 'staff_id')->map(fn ($n) => (int) $n)->all();
        $rows = [];
        foreach ($streams as $stream) {
            $rows = [...$rows, ...$this->fill($timetable, $stream, $teachers)];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            TimetableLesson::insert($chunk);
        }

        app(PublishTimetable::class)->handle($admin, $timetable);
    }

    /**
     * @param  iterable<Stream>  $streams
     */
    private function assignTeachers(User $admin, AcademicYear $year, iterable $streams): void
    {
        $assigned = TeachingAssignment::where('academic_year_id', $year->id)->get(['stream_id', 'subject_id'])
            ->map(fn ($a) => "{$a->stream_id}-{$a->subject_id}")->flip();
        $specialists = [];

        foreach ($streams as $stream) {
            $level = $stream->schoolClass->level;
            $early = ! in_array($level, [SchoolLevel::Jhs, SchoolLevel::Shs], true);
            $classTeacher = null;
            if ($early) {
                $classTeacher = ClassTeacherAssignment::with('staff')->where(['academic_year_id' => $year->id, 'stream_id' => $stream->id])->first()?->staff;
                if ($classTeacher === null) {
                    $classTeacher = $this->newTeacher($admin, 'Class teacher');
                    app(AssignClassTeacher::class)->handle($stream, $classTeacher, $year);
                }
            }

            foreach ($stream->schoolClass->subjects as $subject) {
                if ($assigned->has("{$stream->id}-{$subject->id}")) {
                    continue;
                }
                // One teacher per subject for JHS and for SHS; the specialist subjects for the rest.
                $key = $early ? (in_array($subject->name, self::SPECIALISTS, true) ? "early-{$subject->id}" : null) : "{$level->value}-{$subject->id}";
                $teacher = $key === null ? $classTeacher : ($specialists[$key] ??= $this->newTeacher($admin, "{$subject->name} teacher"));
                app(AssignTeacher::class)->handle($stream, $subject, $teacher, $year);
            }
        }
    }

    private function newTeacher(User $admin, string $title): Staff
    {
        // Walks the first names and surnames at different steps, so names don't repeat for
        // well over a thousand teachers.
        $n = $this->nextName++;
        $first = self::FIRST_NAMES[$n % count(self::FIRST_NAMES)];
        $last = self::SURNAMES[($n * 11 + intdiv($n, count(self::FIRST_NAMES))) % count(self::SURNAMES)];

        return app(CreateStaff::class)->handle(['first_name' => $first, 'last_name' => $last, 'job_title' => $title], [], $admin);
    }

    /**
     * One stream's lessons as rows to insert.
     *
     * @param  array<string, Staff>  $teachers
     * @return list<array<string, mixed>>
     */
    private function fill(Timetable $timetable, Stream $stream, array $teachers): array
    {
        $schedule = TimetableRules::scheduleFor($stream->schoolClass);
        if ($schedule === null) {
            return [];
        }
        $periods = $schedule->periods->where('kind', PeriodKind::Lesson)->values();
        $targets = PeriodTarget::where('school_class_id', $stream->school_class_id)->pluck('periods', 'subject_id');
        $subjects = $stream->schoolClass->subjects->keyBy('id');
        $taken = []; // "weekday-periodId" => true
        $rows = [];

        $groups = []; // each group is placed together in one period: a subject, or an elective block
        if ($stream->schoolClass->level === SchoolLevel::Shs) {
            $electives = TimetableRules::electiveIds();
            foreach ($subjects as $subject) {
                if (! in_array($subject->id, $electives, true)) {
                    $groups[] = [[$subject], (int) ($targets[$subject->id] ?? 0)];
                }
            }
            $blocks = $this->electiveBlocks(array_values(array_map(intval(...), $subjects->keys()->all())));
            foreach ($blocks as $block) {
                $groups[] = [$block, max([0, ...array_map(fn (Subject $s) => (int) ($targets[$s->id] ?? 0), $block)])];
            }
            // Electives the demo does not timetable get 0 a week.
            $offered = array_map(fn (Subject $s) => $s->id, array_merge(...$blocks));
            PeriodTarget::where('school_class_id', $stream->school_class_id)->whereIn('subject_id', $electives)
                ->whereNotIn('subject_id', $offered)->update(['periods' => 0]);
        } else {
            foreach ($subjects as $subject) {
                $groups[] = [[$subject], (int) ($targets[$subject->id] ?? 0)];
            }
        }
        // The hardest to fit first: teachers shared by many classes (specialists), then
        // elective blocks, then subjects with many periods.
        $shared = fn (array $group): int => max([0, ...array_map(fn (Subject $s) => $this->classesTaught[($teachers["{$stream->id}-{$s->id}"] ?? null)->id ?? 0] ?? 0, $group)]);
        usort($groups, fn ($a, $b) => [$shared($b[0]), count($b[0]), $b[1]] <=> [$shared($a[0]), count($a[0]), $a[1]]);

        foreach ($groups as $g => [$group, $count]) {
            $perDay = (int) ceil($count / 5);
            $onDay = array_fill(1, 5, 0);
            for ($n = 0; $n < $count; $n++) {
                $placed = false;
                // Spread over the week, starting on a different day for each subject.
                for ($d = 0; $d < 5 && ! $placed; $d++) {
                    $day = (($g + $n + $d) % 5) + 1;
                    if ($onDay[$day] >= $perDay) {
                        continue;
                    }
                    $slots = $periods->count();
                    for ($p = 0; $p < $slots; $p++) {
                        // Not the same period every day: each day starts looking somewhere else.
                        $period = $periods[($p + $g * 3 + $day * 2) % $slots];
                        if (isset($taken["{$day}-{$period->id}"]) || ! $this->free($group, $stream, $teachers, $day, $period)) {
                            continue;
                        }
                        foreach ($group as $subject) {
                            $rows[] = $this->row($timetable, $stream, $day, $period, $subject);
                            $teacher = $teachers["{$stream->id}-{$subject->id}"] ?? null;
                            if ($teacher !== null) {
                                $this->busy["{$teacher->id}-{$day}"][] = [$period->starts_at, $period->ends_at];
                            }
                        }
                        $taken["{$day}-{$period->id}"] = true;
                        $onDay[$day]++;
                        $placed = true;
                        break;
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * The SHS elective blocks: each elective in exactly one block, and no programme with two of
     * its subjects in the same block (a student can't be in two lessons at once). A greedy
     * colouring: each programme takes its first few electives in turn, and each one goes in the
     * first block that is free for every programme listing that subject.
     *
     * @param  list<int>  $classSubjectIds
     * @return list<list<Subject>>
     */
    private function electiveBlocks(array $classSubjectIds): array
    {
        $programmes = []; // programme id => list of its elective subject ids (all of them)
        $taken = [];      // programme id => the electives the demo timetables
        $subjects = [];   // subject id => Subject
        foreach (Programme::with('subjects')->orderBy('name')->get() as $programme) {
            $types = ProgrammeSubject::where('programme_id', $programme->id)->pluck('type', 'subject_id');
            $electives = $programme->subjects->filter(fn (Subject $s) => ($types[$s->id] ?? null) === SubjectType::Elective
                && in_array($s->id, $classSubjectIds, true))->values();
            $programmes[$programme->id] = $electives->modelKeys();
            $taken[$programme->id] = $electives->take(self::ELECTIVES_TAKEN)->all();
            foreach ($electives as $subject) {
                $subjects[$subject->id] = $subject;
            }
        }

        $blockOf = []; // subject id => block
        foreach ($taken as $list) {
            foreach ($list as $subject) {
                if (isset($blockOf[$subject->id])) {
                    continue;
                }
                // Blocks already used by any programme that lists this subject.
                $used = [];
                foreach ($programmes as $ids) {
                    if (in_array($subject->id, $ids, true)) {
                        foreach ($ids as $other) {
                            if (isset($blockOf[$other])) {
                                $used[$blockOf[$other]] = true;
                            }
                        }
                    }
                }
                $block = 0;
                while (isset($used[$block])) {
                    $block++;
                }
                $blockOf[$subject->id] = $block;
            }
        }

        $blocks = [];
        foreach ($blockOf as $subjectId => $block) {
            $blocks[$block][] = $subjects[$subjectId];
        }
        ksort($blocks);

        return array_values($blocks);
    }

    /**
     * @param  list<Subject>  $group
     * @param  array<string, Staff>  $teachers
     */
    private function free(array $group, Stream $stream, array $teachers, int $day, BellPeriod $period): bool
    {
        foreach ($group as $subject) {
            $teacher = $teachers["{$stream->id}-{$subject->id}"] ?? null;
            foreach ($teacher === null ? [] : ($this->busy["{$teacher->id}-{$day}"] ?? []) as [$start, $end]) {
                if (TimetableRules::overlaps($start, $end, $period->starts_at, $period->ends_at)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Timetable $timetable, Stream $stream, int $day, BellPeriod $period, Subject $subject): array
    {
        $now = now();
        $lab = in_array($subject->name, ['Physics', 'Chemistry', 'Biology', 'Integrated Science', 'Science'], true) && $stream->schoolClass->level !== SchoolLevel::Primary;

        return [
            'school_id' => $stream->school_id, 'timetable_id' => $timetable->id, 'stream_id' => $stream->id, 'bell_period_id' => $period->id,
            'weekday' => $day, 'subject_id' => $subject->id, 'venue' => $lab ? 'Science lab' : null, 'created_at' => $now, 'updated_at' => $now,
        ];
    }
}
