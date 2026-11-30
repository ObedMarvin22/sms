<?php

namespace App\Support\Chat;

use App\Actions\Chat\ChatRules;
use App\Actions\Homework\HomeworkRules;
use App\Enums\ScoreStatus;
use App\Models\AssessmentScore;
use App\Models\AttendanceRecord;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Support\Results\AttendanceSummary;

/**
 * The teacher's context panel beside a conversation (SPEC section 10): the child's attendance
 * this term and recent marks. Marks are only for what this teacher may see: every subject for
 * the class teacher, otherwise the subjects they teach the child. A few small queries, loaded
 * only when the panel is opened (not on every poll). And the child's latest homework.
 */
final class ChatContext
{
    public const RECENT_DAYS = 5;

    public const RECENT_MARKS = 6;

    /**
     * @return array{
     *     term: string|null,
     *     attendance: array{present: int, total: int}|null,
     *     days: list<array{date: string, status: string, label: string}>,
     *     marks: list<array{task: string, subject: string, date: string, mark: string}>,
     *     homework: list<array{title: string, subject: string, due: string|null}>
     * }
     */
    public static function for(Student $student, Staff $staff): array
    {
        $term = Term::current()->first();
        $context = ['term' => $term?->name, 'attendance' => null, 'days' => [], 'marks' => [], 'homework' => []];
        if ($term === null) {
            return $context;
        }

        $context['attendance'] = AttendanceSummary::for($term, [$student->id])[$student->id];

        $records = AttendanceRecord::query()->select('attendance_records.*')
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.attendance_session_id')
            ->with('session')
            ->where('attendance_records.student_id', $student->id)
            ->where('attendance_sessions.term_id', $term->id)
            ->orderByDesc('attendance_sessions.date')->limit(self::RECENT_DAYS)->get();
        foreach ($records as $record) {
            $context['days'][] = [
                'date' => $record->session->date->format('D j M'),
                'status' => $record->status->value,
                'label' => $record->status->label(),
            ];
        }

        foreach (HomeworkRules::forChild($student, $term)->limit(3)->get() as $homework) {
            $context['homework'][] = ['title' => $homework->title, 'subject' => $homework->subject->name, 'due' => $homework->due_on?->format('D j M')];
        }

        $contact = ChatRules::teachersFor($student)[$staff->id] ?? null;
        if ($contact === null) {
            return $context;
        }

        $scores = AssessmentScore::query()->select('assessment_scores.*')
            ->join('assessment_tasks', 'assessment_tasks.id', '=', 'assessment_scores.assessment_task_id')
            ->with('task.subject')
            ->where('assessment_scores.student_id', $student->id)
            ->where('assessment_tasks.term_id', $term->id)
            ->when(! $contact['class_teacher'], fn ($q) => $q->whereHas('task.subject', fn ($s) => $s->whereIn('name', $contact['subjects'])))
            ->orderByDesc('assessment_tasks.given_on')->orderByDesc('assessment_tasks.id')
            ->limit(self::RECENT_MARKS)->get();
        foreach ($scores as $score) {
            $context['marks'][] = [
                'task' => $score->task->name,
                'subject' => $score->task->subject->name,
                'date' => $score->task->given_on->format('j M'),
                'mark' => match ($score->status) {
                    ScoreStatus::Marked => rtrim(rtrim((string) $score->mark, '0'), '.')." / {$score->task->max_mark}",
                    default => ucfirst($score->status->value), // Absent, Exempt
                },
            ];
        }

        return $context;
    }
}
