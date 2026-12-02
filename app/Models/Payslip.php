<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's pay for one month (Sprint 15), with its lines and a snapshot of their details.
 *
 * @property int $id
 * @property int $payroll_run_id
 * @property int $staff_id
 * @property int $days_paid
 * @property int $days_in_month
 * @property int $basic
 * @property int $gross
 * @property int $taxable
 * @property int $ssnit_base
 * @property int $ssnit_employee
 * @property int $ssnit_employer
 * @property int $ssnit_tier1
 * @property int $ssnit_tier2
 * @property int $chargeable
 * @property int $paye
 * @property int $deductions other deductions and loan repayments
 * @property int $net
 * @property array<string, mixed> $snapshot name, staff number, job, department, kind, SSNIT number, Ghana Card, pay method and account
 * @property-read PayrollRun $run
 * @property-read Staff $staff
 * @property-read Collection<int, PayslipLine> $lines
 */
class Payslip extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['payroll_run_id', 'staff_id', 'days_paid', 'days_in_month', 'basic', 'gross', 'taxable', 'ssnit_base', 'ssnit_employee',
        'ssnit_employer', 'ssnit_tier1', 'ssnit_tier2', 'chargeable', 'paye', 'deductions', 'net', 'snapshot'];

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    /**
     * @return HasMany<PayslipLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class);
    }

    protected function casts(): array
    {
        $ints = array_fill_keys(['days_paid', 'days_in_month', 'basic', 'gross', 'taxable', 'ssnit_base', 'ssnit_employee', 'ssnit_employer',
            'ssnit_tier1', 'ssnit_tier2', 'chargeable', 'paye', 'deductions', 'net'], 'integer');

        return [...$ints, 'snapshot' => 'encrypted:array'];
    }
}
