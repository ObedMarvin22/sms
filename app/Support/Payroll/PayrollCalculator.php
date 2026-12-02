<?php

namespace App\Support\Payroll;

use App\Models\PayrollRates;
use InvalidArgumentException;

/**
 * SSNIT and PAYE for one month's pay (Sprint 15, step 1), in whole pesewas.
 *
 * SSNIT is worked out on basic salary, held between the year's lowest and highest insurable
 * earnings: the employee pays 5.5% and the employer 13%; of that 18.5%, 13.5% goes to SSNIT
 * (Tier 1) and the rest to the person's Tier 2 trustee. Staff who pay no SSNIT (national service,
 * volunteers) pay none of it.
 *
 * PAYE is worked out on chargeable income: taxable pay less the employee's SSNIT, through the
 * monthly bands. Each band's tax is kept exact (pesewas × basis points) and the total rounded
 * to the nearest pesewa once, half up, so a pesewa is never lost or gained band by band.
 */
final class PayrollCalculator
{
    public function __construct(private PayrollRates $rates) {}

    /**
     * @return array{base: int, employee: int, employer: int, tier1: int, tier2: int}
     */
    public function ssnit(int $basic, bool $pays = true): array
    {
        if (! $pays || $basic <= 0) {
            return ['base' => 0, 'employee' => 0, 'employer' => 0, 'tier1' => 0, 'tier2' => 0];
        }
        $r = $this->rates;
        $base = max($r->ssnit_min_pesewas, min($basic, $r->ssnit_max_pesewas));
        $employee = self::percent($base, $r->ssnit_employee_bp);
        $employer = self::percent($base, $r->ssnit_employer_bp);
        $tier1 = self::percent($base, $r->ssnit_tier1_bp);

        // Tier 2 is what is left, so the tiers always add up to the two contributions.
        return ['base' => $base, 'employee' => $employee, 'employer' => $employer, 'tier1' => $tier1, 'tier2' => $employee + $employer - $tier1];
    }

    /**
     * PAYE on chargeable income.
     */
    public function paye(int $chargeable): int
    {
        if ($chargeable <= 0) {
            return 0;
        }
        $left = $chargeable;
        $units = 0; // pesewas × basis points
        foreach ($this->rates->paye_bands as [$width, $rate]) {
            $slice = $width === null ? $left : min($left, (int) $width);
            $units += $slice * (int) $rate;
            $left -= $slice;
            if ($left <= 0) {
                break;
            }
        }
        if ($left > 0) {
            throw new InvalidArgumentException('The PAYE bands must end with an open band (no width).');
        }

        return intdiv($units + 5000, 10000);
    }

    /**
     * One month's pay for one person.
     *
     * @return array{gross: int, taxable: int, ssnit: array{base: int, employee: int, employer: int, tier1: int, tier2: int}, chargeable: int, paye: int}
     */
    public function month(int $basic, int $taxableAllowances, int $otherPay, bool $paysSsnit): array
    {
        $ssnit = $this->ssnit($basic, $paysSsnit);
        $taxable = $basic + $taxableAllowances;
        $chargeable = max(0, $taxable - $ssnit['employee']);

        return [
            'gross' => $taxable + $otherPay,
            'taxable' => $taxable,
            'ssnit' => $ssnit,
            'chargeable' => $chargeable,
            'paye' => $this->paye($chargeable),
        ];
    }

    /**
     * $amount × basis points / 10,000, to the nearest pesewa (half up).
     */
    public static function percent(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + 5000, 10000);
    }
}
