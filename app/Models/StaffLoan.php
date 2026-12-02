<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A loan or salary advance repaid from pay (Sprint 15, Obed's choice C): a fixed amount a month
 * from its first month until the balance is cleared. What has been repaid comes from payslips.
 *
 * @property int $id
 * @property int $staff_id
 * @property string $label
 * @property int $principal
 * @property int $monthly
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable|null $stopped_at
 * @property int|null $created_by
 */
class StaffLoan extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['staff_id', 'label', 'principal', 'monthly', 'starts_on', 'created_by'];

    protected function casts(): array
    {
        return ['principal' => 'integer', 'monthly' => 'integer', 'starts_on' => 'immutable_date', 'stopped_at' => 'immutable_datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('payroll')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
