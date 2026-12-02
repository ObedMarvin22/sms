<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A one-off line for one person in one month (Sprint 15): a bonus, overtime or a deduction for
 * a draft month, or the correction of a locked month carried into a later one.
 *
 * @property int $id
 * @property int $staff_id
 * @property CarbonImmutable $month
 * @property string $kind pay | deduction
 * @property string $label
 * @property int $amount
 * @property bool $taxable
 * @property string|null $reason
 * @property int|null $corrects_payslip_id
 * @property int|null $created_by
 */
class PayrollAdjustment extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['staff_id', 'month', 'kind', 'label', 'amount', 'taxable', 'reason', 'corrects_payslip_id', 'created_by'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'amount' => 'integer', 'taxable' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('payroll')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
