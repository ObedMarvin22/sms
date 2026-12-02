<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A kind of staff leave a school gives (Sprint 14): annual, sick, maternity…
 *
 * @property int $id
 * @property string $name
 * @property int|null $days_per_year null: no limit, only recorded
 * @property string $counts "working" (weekdays the school is open) or "calendar"
 * @property string $for "all", "female" or "male"
 * @property bool $paid
 * @property int $carry_over_max days of this year's that may move to next year
 * @property bool $active
 * @property int $sequence
 */
class LeaveType extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    public const WORKING = 'working';

    public const CALENDAR = 'calendar';

    /** @var list<string> */
    protected $fillable = ['name', 'days_per_year', 'counts', 'for', 'paid', 'carry_over_max', 'active', 'sequence'];

    /** @var array<string, mixed> */
    protected $attributes = ['counts' => 'working', 'for' => 'all', 'paid' => true, 'carry_over_max' => 0, 'active' => true, 'sequence' => 0];

    public function limited(): bool
    {
        return $this->days_per_year !== null;
    }

    public function appliesTo(Staff $staff): bool
    {
        return $this->for === 'all' || $staff->gender?->value === $this->for;
    }

    protected function casts(): array
    {
        return ['days_per_year' => 'integer', 'paid' => 'boolean', 'carry_over_max' => 'integer', 'active' => 'boolean', 'sequence' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('leave')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
