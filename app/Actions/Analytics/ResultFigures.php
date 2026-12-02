<?php

namespace App\Actions\Analytics;

use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TermResult;
use App\Support\Analytics\Figure;
use Illuminate\Support\Collection;

/**
 * Results for the dashboards (Sprint 13, step 5), from the compiled term results (each pupil's
 * total out of 100 in each subject, as on the report card). A result of 50 or more is a pass.
 * Plain numbers, so they can be cached.
 *
 * @phpstan-type Row object{student_id: int, subject_id: int, stream_id: int, class_id: int, total: float}&\stdClass
 */
class ResultFigures
{
    public const PASS_MARK = 50;

    public const FALL = 10.0; // points a pupil's average must drop to be listed

    /** @var list<array{from: int, label: string}> score bands, highest first */
    public const BANDS = [
        ['from' => 80, 'label' => '80 and above'], ['from' => 70, 'label' => '70–79'], ['from' => 60, 'label' => '60–69'],
        ['from' => 50, 'label' => '50–59'], ['from' => 0, 'label' => 'Below 50'],
    ];

    /**
     * @return array{
     *     count: int, average: float|null, pass: float|null, pupils: int,
     *     previous: array{name: string, average: float|null, pass: float|null}|null,
     *     classes: list<array{label: string, class_id: int, average: float|null, pass: float|null, count: int, before: float|null}>,
     *     subjects: list<array{label: string, subject_id: int, average: float|null, pass: float|null, count: int, before: float|null, bands: list<int>}>,
     *     falling: list<array{student_id: int, name: string, stream: string, before: float, now: float, change: float}>,
     *     teachers: list<array{name: string, staff_id: int, average: float|null, pass: float|null, count: int, teaches: string}>
     * }
     */
    public function handle(Term $term, ?int $classId = null): array
    {
        $now = $this->rows($term, $classId);
        $previousTerm = $this->previousTerm($term);
        $before = $previousTerm === null ? collect() : $this->rows($previousTerm, $classId);

        return [
            'count' => $now->count(),
            'average' => $this->mean($now),
            'pass' => $this->passRate($now),
            'pupils' => $now->pluck('student_id')->unique()->count(),
            'previous' => $previousTerm === null || $before->isEmpty() ? null
                : ['name' => $previousTerm->name, 'average' => $this->mean($before), 'pass' => $this->passRate($before)],
            'classes' => $this->byClass($now, $before),
            'subjects' => $this->bySubject($now, $before),
            'falling' => $this->falling($now, $before),
            'teachers' => $this->byTeacher($term, $now),
        ];
    }

    /**
     * The term before: the previous one this year, else the last of the year before.
     */
    public function previousTerm(Term $term): ?Term
    {
        return Term::whereDate('starts_on', '<', $term->starts_on)->orderByDesc('starts_on')->first();
    }

    /**
     * Compiled results with a total, and each one's class.
     *
     * @return Collection<int, Row>
     */
    private function rows(Term $term, ?int $classId): Collection
    {
        return TermResult::query()->join('streams', 'streams.id', '=', 'term_results.stream_id')
            ->where('term_results.term_id', $term->id)->whereNotNull('term_results.total')
            ->when($classId !== null, fn ($q) => $q->where('streams.school_class_id', $classId))
            ->get(['term_results.student_id', 'term_results.subject_id', 'term_results.stream_id', 'streams.school_class_id AS class_id', 'term_results.total'])
            ->toBase()
            ->map(fn (TermResult $r) => (object) [
                'student_id' => (int) $r->student_id, 'subject_id' => (int) $r->subject_id, 'stream_id' => (int) $r->stream_id,
                'class_id' => (int) $r->getAttribute('class_id'), 'total' => (float) $r->total,
            ]);
    }

    /**
     * @param  Collection<int, Row>  $rows
     */
    private function mean(Collection $rows): ?float
    {
        return $rows->isEmpty() ? null : round((float) $rows->avg('total'), 1);
    }

    /**
     * @param  Collection<int, Row>  $rows
     */
    private function passRate(Collection $rows): ?float
    {
        return Figure::rate($rows->filter(fn ($r) => $r->total >= self::PASS_MARK)->count(), $rows->count());
    }

    /**
     * @param  Collection<int, Row>  $now
     * @param  Collection<int, Row>  $before
     * @return list<array{label: string, class_id: int, average: float|null, pass: float|null, count: int, before: float|null}>
     */
    private function byClass(Collection $now, Collection $before): array
    {
        $classes = SchoolClass::whereIn('id', $now->pluck('class_id')->unique())->orderBy('sequence')->get();

        return array_values($classes->map(fn ($c) => [
            'label' => $c->name, 'class_id' => $c->id,
            'average' => $this->mean($now->where('class_id', $c->id)), 'pass' => $this->passRate($now->where('class_id', $c->id)),
            'count' => $now->where('class_id', $c->id)->count(), 'before' => $this->mean($before->where('class_id', $c->id)),
        ])->all());
    }

    /**
     * Subjects, strongest first, with how the results spread across the score bands.
     *
     * @param  Collection<int, Row>  $now
     * @param  Collection<int, Row>  $before
     * @return list<array{label: string, subject_id: int, average: float|null, pass: float|null, count: int, before: float|null, bands: list<int>}>
     */
    private function bySubject(Collection $now, Collection $before): array
    {
        $names = Subject::whereIn('id', $now->pluck('subject_id')->unique())->pluck('name', 'id');
        $rows = [];
        foreach ($now->groupBy('subject_id') as $subjectId => $results) {
            $bands = array_fill(0, count(self::BANDS), 0);
            foreach ($results as $r) {
                foreach (self::BANDS as $i => $band) {
                    if ($r->total >= $band['from']) {
                        $bands[$i]++;
                        break;
                    }
                }
            }
            $rows[] = [
                'label' => (string) ($names[$subjectId] ?? '—'), 'subject_id' => (int) $subjectId,
                'average' => $this->mean($results), 'pass' => $this->passRate($results), 'count' => $results->count(),
                'before' => $this->mean($before->where('subject_id', $subjectId)), 'bands' => $bands,
            ];
        }
        usort($rows, fn ($a, $b) => [$b['average'], $a['label']] <=> [$a['average'], $b['label']]);

        return $rows;
    }

    /**
     * Pupils whose average across their subjects fell by FALL points or more since last term,
     * biggest fall first.
     *
     * @param  Collection<int, Row>  $now
     * @param  Collection<int, Row>  $before
     * @return list<array{student_id: int, name: string, stream: string, before: float, now: float, change: float}>
     */
    private function falling(Collection $now, Collection $before): array
    {
        if ($before->isEmpty()) {
            return [];
        }
        $was = $before->groupBy('student_id')->map(fn ($r) => (float) $r->avg('total'));
        $changes = [];
        foreach ($now->groupBy('student_id') as $studentId => $results) {
            if (! $was->has($studentId)) {
                continue;
            }
            $avg = (float) $results->avg('total');
            if ($was[$studentId] - $avg >= self::FALL) {
                $changes[(int) $studentId] = ['before' => round($was[$studentId], 1), 'now' => round($avg, 1)];
            }
        }
        $students = Student::with('currentEnrolment.stream')->whereIn('id', array_keys($changes))->get()->keyBy('id');
        $rows = [];
        foreach ($changes as $id => $c) {
            $student = $students->get($id);
            if ($student !== null) {
                $rows[] = ['student_id' => $id, 'name' => $student->full_name, 'stream' => $student->currentEnrolment->stream->full_name ?? '—',
                    'before' => $c['before'], 'now' => $c['now'], 'change' => round($c['now'] - $c['before'], 1)];
            }
        }
        usort($rows, fn ($a, $b) => $a['change'] <=> $b['change']);

        return $rows;
    }

    /**
     * Each teacher's results this term, from who taught each subject in each class this year.
     * For heads only (Obed's choice D).
     *
     * @param  Collection<int, Row>  $now
     * @return list<array{name: string, staff_id: int, average: float|null, pass: float|null, count: int, teaches: string}>
     */
    private function byTeacher(Term $term, Collection $now): array
    {
        $assignments = TeachingAssignment::with(['staff', 'subject'])->where('academic_year_id', $term->academic_year_id)->get();
        $teacherOf = $assignments->mapWithKeys(fn (TeachingAssignment $a) => ["{$a->stream_id}:{$a->subject_id}" => $a->staff_id]);
        $byTeacher = $now->groupBy(fn ($r) => $teacherOf->get("{$r->stream_id}:{$r->subject_id}", 0));
        $rows = [];
        foreach ($assignments->groupBy('staff_id') as $staffId => $list) {
            $results = $byTeacher->get($staffId, collect());
            if ($results->isEmpty()) {
                continue;
            }
            /** @var Staff $staff */
            $staff = $list->first()->staff;
            $rows[] = [
                'name' => $staff->full_name, 'staff_id' => (int) $staffId,
                'average' => $this->mean($results), 'pass' => $this->passRate($results), 'count' => $results->count(),
                'teaches' => $list->map(fn (TeachingAssignment $a) => $a->subject->name)->unique()->sort()->take(3)->join(', ')
                    .($list->pluck('subject_id')->unique()->count() > 3 ? '…' : ''),
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $rows;
    }
}
