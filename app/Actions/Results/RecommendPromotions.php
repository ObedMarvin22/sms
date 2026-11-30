<?php

namespace App\Actions\Results;

use App\Models\GradeScale;
use App\Models\ReportCard;
use App\Models\Stream;
use App\Models\Term;

/**
 * The end-of-year recommendation for each student of a stream: their year's average (the mean
 * of their term averages) against the level's promotion rule. Below the minimum: repeat.
 * No rule, or no averages yet (early years): promote. The head can override either way.
 */
class RecommendPromotions
{
    public const PROMOTE = 'promote';

    public const REPEAT = 'repeat';

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{average: float|null, recommended: string, minimum: int|null}> student id => recommendation
     */
    public function handle(Stream $stream, int $yearId, array $studentIds): array
    {
        $stream->loadMissing('schoolClass');
        $minimum = GradeScale::where('level', $stream->schoolClass->level)->value('promotion_min_average');
        $minimum = $minimum === null ? null : (int) $minimum;

        $averages = [];
        $termIds = Term::where('academic_year_id', $yearId)->pluck('id');
        foreach (ReportCard::whereIn('term_id', $termIds)->whereIn('student_id', $studentIds)->whereNotNull('average')->get(['student_id', 'average']) as $card) {
            $averages[$card->student_id][] = (float) $card->average;
        }

        $recommendations = [];
        foreach ($studentIds as $id) {
            $average = isset($averages[$id]) ? round(array_sum($averages[$id]) / count($averages[$id]), 2) : null;
            $recommendations[$id] = [
                'average' => $average,
                'recommended' => $minimum !== null && $average !== null && round($average) < $minimum ? self::REPEAT : self::PROMOTE,
                'minimum' => $minimum,
            ];
        }

        return $recommendations;
    }
}
