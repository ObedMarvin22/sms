<?php

namespace App\Models;

use App\Enums\PayrollStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school's payroll for one month (Sprint 15).
 *
 * @property int $id
 * @property CarbonImmutable $month
 * @property PayrollStatus $status
 * @property int|null $payroll_rates_id
 * @property int|null $prepared_by
 * @property int|null $submitted_by
 * @property CarbonImmutable|null $submitted_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $paid_on
 * @property int|null $paid_by
 * @property CarbonImmutable|null $ssnit_paid_on
 * @property CarbonImmutable|null $paye_paid_on
 * @property-read PayrollRates|null $rates
 * @property-read Collection<int, Payslip> $payslips
 */
class PayrollRun extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['month', 'payroll_rates_id', 'prepared_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    /**
     * @return BelongsTo<PayrollRates, $this>
     */
    public function rates(): BelongsTo
    {
        return $this->belongsTo(PayrollRates::class, 'payroll_rates_id');
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * SSNIT is due by the 14th of the next month, PAYE by the 15th.
     *
     * @return array{ssnit: CarbonImmutable, paye: CarbonImmutable}
     */
    public function deadlines(): array
    {
        $next = $this->month->addMonthNoOverflow();

        return ['ssnit' => $next->setDay(14), 'paye' => $next->setDay(15)];
    }

    public function name(): string
    {
        return $this->month->format('F Y');
    }

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'status' => PayrollStatus::class, 'submitted_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime', 'paid_on' => 'immutable_date', 'ssnit_paid_on' => 'immutable_date', 'paye_paid_on' => 'immutable_date'];
    }
}
