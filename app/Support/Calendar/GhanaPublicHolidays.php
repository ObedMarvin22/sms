<?php

namespace App\Support\Calendar;

use Carbon\CarbonImmutable;

/**
 * Ghana's statutory public holidays with a date that can be worked out, as amended by the
 * Public Holidays and Commemorative Days (Amendment) Act, 2025 (Act 1142): Republic Day
 * (1 July) restored, Founder's Day moved to 21 September, 4 August dropped.
 *
 * Not included, because they follow the moon and are announced each year: Eid al-Fitr, Shaqq
 * Day (the day after) and Eid al-Adha. The President may also move a midweek holiday to the
 * Friday or Monday. Schools add or move those on the Calendar screen; every date is editable.
 */
final class GhanaPublicHolidays
{
    /**
     * @return list<array{date: CarbonImmutable, title: string}>
     */
    public static function for(int $year): array
    {
        $easter = self::easterSunday($year);
        $firstFridayOfDecember = CarbonImmutable::create($year, 12, 1)->startOfDay();
        while (! $firstFridayOfDecember->isFriday()) {
            $firstFridayOfDecember = $firstFridayOfDecember->addDay();
        }

        $days = [
            [CarbonImmutable::create($year, 1, 1), "New Year's Day"],
            [CarbonImmutable::create($year, 1, 7), 'Constitution Day'],
            [CarbonImmutable::create($year, 3, 6), 'Independence Day'],
            [$easter->subDays(2), 'Good Friday'],
            [$easter->addDay(), 'Easter Monday'],
            [CarbonImmutable::create($year, 5, 1), 'May Day'],
            [CarbonImmutable::create($year, 7, 1), 'Republic Day'],
            [CarbonImmutable::create($year, 9, 21), "Founder's Day"],
            [$firstFridayOfDecember, "Farmers' Day"],
            [CarbonImmutable::create($year, 12, 25), 'Christmas Day'],
            [CarbonImmutable::create($year, 12, 26), 'Boxing Day'],
        ];

        $list = array_map(fn (array $d) => ['date' => $d[0]->startOfDay(), 'title' => $d[1]], $days);
        usort($list, fn ($a, $b) => $a['date'] <=> $b['date']);

        return $list;
    }

    /**
     * Western Easter Sunday (the anonymous Gregorian computus), without the calendar extension.
     */
    public static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day)->startOfDay();
    }
}
