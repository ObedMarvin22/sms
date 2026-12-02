<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A line of someone's monthly pay (Sprint 15): basic salary, an allowance or a deduction, from
 * a month until it ends.
 *
 * @property int $id
 * @property int $staff_id
 * @property string $kind basic | allowance | deduction
 * @property string $label
 * @property int $amount pesewas a month
 * @property bool $taxable
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property int|null $created_by
 */
class PayItem extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    public const BASIC = 'basic';

    public const ALLOWANCE = 'allowance';

    public const DEDUCTION = 'deduction';

    /** @var list<string> */
    protected $fillable = ['staff_id', 'kind', 'label', 'amount', 'taxable', 'starts_on', 'ends_on', 'created_by'];

    /**
     * Items that apply in a month.
     *
     * @param  Builder<PayItem>  $query
     */
    public function scopeIn(Builder $query, CarbonImmutable $month): void
    {
        $query->whereDate('starts_on', '<=', $month->endOfMonth())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $month->startOfMonth()));
    }

    protected function casts(): array
    {
        return ['amount' => 'integer', 'taxable' => 'boolean', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('payroll')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
