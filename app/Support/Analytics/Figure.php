<?php

namespace App\Support\Analytics;

use App\Support\Money\Money;

/**
 * How a dashboard number is written: "92.4%", "GH₵12,500.00", "1,204", or "—" when there is
 * nothing to show (no register taken, nothing billed). Charts, cards and exports all use it, so
 * the same figure reads the same everywhere.
 */
final class Figure
{
    public const PERCENT = 'percent';

    public const MONEY = 'money'; // values in pesewas

    public const NUMBER = 'number';

    public const SCORE = 'score'; // a mark out of 100, one decimal

    public static function format(int|float|null $value, string $as = self::NUMBER): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($as) {
            self::PERCENT => number_format($value, 1).'%',
            self::MONEY => Money::pesewas((int) round($value))->format(),
            self::SCORE => number_format($value, 1),
            default => number_format($value),
        };
    }

    /**
     * A part of a whole as a percentage, or null when the whole is nothing.
     */
    public static function rate(int|float $part, int|float $whole): ?float
    {
        return $whole > 0 ? round($part * 100 / $whole, 1) : null;
    }

    /**
     * A round number at or above $max for the top of an axis: 87 → 100, 1,340 → 1,500.
     */
    public static function niceCeiling(float $max): float
    {
        if ($max <= 0) {
            return 1;
        }
        $magnitude = 10 ** floor(log10($max));
        foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10] as $step) {
            if ($step * $magnitude >= $max) {
                return $step * $magnitude;
            }
        }

        return 10 * $magnitude;
    }
}
