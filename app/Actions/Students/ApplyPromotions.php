<?php

namespace App\Actions\Students;

use App\Actions\Results\RecommendPromotions;
use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\Stream;
use App\Models\Student;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Applies the end-of-year decisions for a stream, checking them against each student's
 * recommendation first. Following the recommendation needs no more than running promotion;
 * going against it (promoting a student recommended to repeat, or the other way round) is the
 * head's call (grades.approve) and needs a reason. Every override is logged.
 */
class ApplyPromotions
{
    public function __construct(private RecommendPromotions $recommend, private PromoteStudents $promote) {}

    /**
     * @param  array<int, array{action: string, stream_id?: int|string|null}>  $decisions  student id => decision
     */
    public function handle(User $by, Stream $from, AcademicYear $thisYear, AcademicYear $nextYear, array $decisions, string $reason = ''): int
    {
        $recommendations = $this->recommend->handle($from, $thisYear->id, array_map(intval(...), array_keys($decisions)));
        $reason = preg_replace('/\s+/', ' ', trim($reason)) ?? '';

        $overrides = [];
        foreach ($decisions as $studentId => $decision) {
            $recommended = $recommendations[(int) $studentId]['recommended'];
            $chosen = $decision['action'];
            $overrides[(int) $studentId] = in_array($chosen, [RecommendPromotions::PROMOTE, RecommendPromotions::REPEAT], true) && $chosen !== $recommended;
        }
        $overrides = array_keys(array_filter($overrides));

        if ($overrides !== []) {
            if (! $by->can(PermissionKey::GradesApprove->value)) {
                $names = Student::whereKey($overrides)->get()->map(fn (Student $s) => $s->full_name)->implode(', ');
                throw ValidationException::withMessages(['decisions' => "Only the head can go against the recommendation for: {$names}."]);
            }
            if (mb_strlen($reason) < 5) {
                throw ValidationException::withMessages(['reason' => 'Give a short reason for going against the recommendation.']);
            }
        }

        $count = $this->promote->handle($from, $nextYear, $decisions);

        foreach ($overrides as $studentId) {
            activity('grades')->performedOn(Student::findOrFail($studentId))->causedBy($by)->event('promotion_override')
                ->withProperties([
                    'recommended' => $recommendations[$studentId]['recommended'],
                    'decided' => $decisions[$studentId]['action'],
                    'average' => $recommendations[$studentId]['average'],
                    'reason' => $reason,
                ])->log('promotion recommendation overridden');
        }

        return $count;
    }
}
