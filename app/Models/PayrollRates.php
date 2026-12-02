<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Ghana's payroll rates from a month on (Sprint 15): PAYE bands and SSNIT rates and limits. A
 * platform table (every school uses the same law), changed only by Orange Tree in the console.
 *
 * @property int $id
 * @property CarbonImmutable $effective_from always the first of a month
 * @property list<array{0: int|null, 1: int}> $paye_bands [width in pesewas (null: the rest), rate in basis points]
 * @property int $ssnit_employee_bp 550 = 5.5%
 * @property int $ssnit_employer_bp
 * @property int $ssnit_tier1_bp of the total, what goes to SSNIT (Tier 1); the rest goes to Tier 2
 * @property int $ssnit_min_pesewas
 * @property int $ssnit_max_pesewas
 * @property string|null $note
 * @property int|null $created_by
 */
class PayrollRates extends Model
{
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['effective_from', 'paye_bands', 'ssnit_employee_bp', 'ssnit_employer_bp', 'ssnit_tier1_bp', 'ssnit_min_pesewas', 'ssnit_max_pesewas', 'note', 'created_by'];

    /**
     * The rates in force in a month, or null before the first.
     */
    public static function for(CarbonImmutable $month): ?self
    {
        return self::whereDate('effective_from', '<=', $month->startOfMonth())->orderByDesc('effective_from')->first();
    }

    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date', 'paye_bands' => 'array',
            'ssnit_employee_bp' => 'integer', 'ssnit_employer_bp' => 'integer', 'ssnit_tier1_bp' => 'integer',
            'ssnit_min_pesewas' => 'integer', 'ssnit_max_pesewas' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('payroll')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
