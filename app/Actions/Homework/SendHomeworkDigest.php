<?php

namespace App\Actions\Homework;

use App\Enums\GuardianAccess;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\Student;
use App\Models\Term;
use App\Notifications\HomeworkSummary;
use Illuminate\Support\Collection;

/**
 * The 17:00 summary (Obed's choice): one web push per family with today's new homework, e.g.
 * "Kofi: Mathematics, Science". Only guardians who turned notices on for a device and see the
 * child in the app; nothing on a day with no homework. Run by homework:summary.
 */
class SendHomeworkDigest
{
    public function handle(): int
    {
        $term = Term::current()->first();
        if ($term === null) {
            return 0;
        }

        $today = Homework::with('subject')->where('term_id', $term->id)->where('created_at', '>=', today())->get();
        if ($today->isEmpty()) {
            return 0;
        }

        $enrolments = Enrolment::current()->with('student')->whereIn('stream_id', $today->pluck('stream_id')->unique())->get();
        $links = GuardianStudent::whereIn('student_id', $enrolments->pluck('student_id'))
            ->where('access_level', '!=', GuardianAccess::None->value)
            ->whereIn('guardian_id', Guardian::whereHas('pushSubscriptions')->select('id'))
            ->get()->groupBy('guardian_id');

        $sent = 0;
        foreach ($links as $guardianId => $guardianLinks) {
            $lines = [];
            foreach ($guardianLinks as $link) {
                $enrolment = $enrolments->firstWhere('student_id', $link->student_id);
                if ($enrolment === null) {
                    continue;
                }
                $subjects = $this->subjectsFor($enrolment->student, $term, $today);
                if ($subjects->isNotEmpty()) {
                    $lines[] = ['child_id' => $enrolment->student_id, 'text' => "{$enrolment->student->first_name}: {$subjects->implode(', ')}"];
                }
            }
            if ($lines === []) {
                continue;
            }
            Guardian::find($guardianId)?->notify(new HomeworkSummary($lines));
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  Collection<int, Homework>  $today
     * @return Collection<int, string>
     */
    private function subjectsFor(Student $student, Term $term, Collection $today): Collection
    {
        $visible = HomeworkRules::forChild($student, $term)->where('created_at', '>=', today())->pluck('id')->all();

        return $today->whereIn('id', $visible)->map(fn (Homework $h) => $h->subject->name)->unique()->sort()->values();
    }
}
