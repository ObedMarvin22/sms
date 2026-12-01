<?php

namespace App\Support\Timetable;

use App\Enums\SchoolLevel;

/**
 * Usual periods a week per subject and level, used to fill in a school's targets (all
 * editable). They fit the usual school days: a Primary week has 40 lessons, a Secondary week 45.
 * SHS electives run side by side in blocks, so an SHS class's total is more than its week.
 */
final class DefaultPeriodTargets
{
    /** Periods a week for a subject with no usual number. */
    public const FALLBACK = 2;

    /** @var array<string, array<string, int>> level => subject => periods */
    private const TARGETS = [
        'creche' => ['Personal, Social and Emotional Development' => 6, 'Communication and Language' => 6, 'Early Numeracy' => 6, 'Physical Development' => 6, 'Creative Play' => 6],
        'nursery' => ['Personal, Social and Emotional Development' => 6, 'Communication and Language' => 6, 'Early Numeracy' => 6, 'Physical Development' => 6, 'Creative Play' => 6],
        'kg' => ['Language and Literacy' => 8, 'Numeracy' => 8, 'Creative Arts' => 6, 'Our World Our People' => 6, 'Physical Education' => 4],
        'primary' => [
            'English Language' => 6, 'Mathematics' => 6, 'Science' => 5, 'Our World Our People' => 4, 'Ghanaian Language' => 4,
            'Creative Arts' => 3, 'Religious and Moral Education' => 3, 'Physical Education' => 2, 'Computing' => 3, 'French' => 2,
        ],
        'jhs' => [
            'English Language' => 6, 'Mathematics' => 6, 'Science' => 5, 'Social Studies' => 4, 'Religious and Moral Education' => 3,
            'Computing' => 3, 'Career Technology' => 4, 'Creative Arts and Design' => 4, 'Ghanaian Language' => 3, 'French' => 3,
            'Physical and Health Education' => 2,
        ],
        // Core subjects; every elective gets SHS_ELECTIVE.
        'shs' => ['English Language' => 5, 'Core Mathematics' => 5, 'Integrated Science' => 5, 'Social Studies' => 4],
    ];

    public const SHS_ELECTIVE = 5;

    public static function for(SchoolLevel $level, string $subject): int
    {
        return self::TARGETS[$level->value][$subject] ?? ($level === SchoolLevel::Shs ? self::SHS_ELECTIVE : self::FALLBACK);
    }
}
