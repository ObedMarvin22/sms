<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One person's days of one leave type for one academic year, when they differ from the type's
 * (part-time, joined mid-year) or include days carried over (Sprint 14).
 *
 * @property int $id
 * @property int $staff_id
 * @property int $leave_type_id
 * @property int $academic_year_id
 * @property int|null $days null: the type's days
 * @property int $carried
 */
class LeaveEntitlement extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['staff_id', 'leave_type_id', 'academic_year_id', 'days', 'carried'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'carried' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('leave')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
