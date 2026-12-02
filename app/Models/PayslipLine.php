<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/**
 * A line on a payslip (Sprint 15): pay (basic, an allowance, a bonus) or something taken off
 * (a deduction, a loan repayment). SSNIT and PAYE are on the payslip itself.
 *
 * @property int $id
 * @property int $payslip_id
 * @property string $kind pay | deduction | loan
 * @property string $label
 * @property int $amount
 * @property bool $taxable
 * @property int|null $staff_loan_id
 * @property int|null $payroll_adjustment_id
 */
class PayslipLine extends Model
{
    use BelongsToSchool;

    public const PAY = 'pay';

    public const DEDUCTION = 'deduction';

    public const LOAN = 'loan';

    /** @var list<string> */
    protected $fillable = ['payslip_id', 'kind', 'label', 'amount', 'taxable', 'staff_loan_id', 'payroll_adjustment_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'taxable' => 'boolean'];
    }
}
