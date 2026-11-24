<?php

namespace App\Actions\Results;

use App\Enums\SchoolLevel;
use App\Models\GradeScale;
use Illuminate\Validation\ValidationException;

/**
 * Sets a level's promotion rule: the year's average (0–100) a student needs to be recommended
 * for promotion, or none. The level needs a grade scale first. Logged with the scale.
 */
class SetPromotionRule
{
    public function handle(SchoolLevel $level, int|string|null $minAverage): GradeScale
    {
        $scale = GradeScale::where('level', $level)->first();
        if ($scale === null) {
            throw ValidationException::withMessages(['promotion_min_average' => "Set up {$level->label()}'s grade scale first."]);
        }

        $value = $minAverage === null || $minAverage === '' ? null : filter_var($minAverage, FILTER_VALIDATE_INT);
        if ($value === false || ($value !== null && ($value < 1 || $value > 100))) {
            throw ValidationException::withMessages(['promotion_min_average' => 'Use a whole number from 1 to 100, or leave it empty for no rule.']);
        }

        $scale->forceFill(['promotion_min_average' => $value])->save();

        activity('grades')->performedOn($scale)->event('promotion_rule_set')
            ->withProperties(['level' => $level->value, 'promotion_min_average' => $value])
            ->log($value === null ? 'promotion rule removed' : "promotion needs an average of {$value}");

        return $scale;
    }
}
