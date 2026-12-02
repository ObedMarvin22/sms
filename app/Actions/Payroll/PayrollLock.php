<?php

namespace App\Actions\Payroll;

use App\Models\PayrollRun;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approved months never change (Sprint 15): pay details cannot start or end in a month whose
 * payroll is approved or paid, nor before it.
 */
final class PayrollLock
{
    public static function lastLocked(): ?CarbonImmutable
    {
        $month = PayrollRun::whereIn('status', ['approved', 'paid'])->max('month');

        return $month === null ? null : CarbonImmutable::parse((string) $month);
    }

    public static function assertOpen(CarbonImmutable $month, string $field): void
    {
        $locked = self::lastLocked();
        if ($locked !== null && $month->startOfMonth()->lte($locked)) {
            throw ValidationException::withMessages([$field => "Payroll is approved up to {$locked->format('F Y')}. Changes start from ".$locked->addMonth()->format('F Y').', or are made as corrections.']);
        }
    }

    /**
     * For use inside a transaction: locks the school's runs so two people cannot approve and
     * change pay at the same moment.
     */
    public static function hold(): void
    {
        DB::table('payroll_runs')->where('school_id', app(CurrentSchool::class)->require()->id)->lockForUpdate()->get(['id']);
    }
}
