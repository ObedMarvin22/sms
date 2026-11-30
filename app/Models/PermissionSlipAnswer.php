<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A guardian's answer to a permission slip for one child; final once given.
 *
 * @property int $id
 * @property int $permission_slip_id
 * @property int $student_id
 * @property int $guardian_id
 * @property bool $agreed
 * @property int|null $ledger_entry_id The charge, when the slip had a cost.
 * @property CarbonImmutable $created_at
 * @property-read PermissionSlip $slip
 * @property-read Student $student
 * @property-read Guardian $guardian
 */
class PermissionSlipAnswer extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['permission_slip_id', 'student_id', 'guardian_id', 'agreed', 'ledger_entry_id'];

    /**
     * @return BelongsTo<PermissionSlip, $this>
     */
    public function slip(): BelongsTo
    {
        return $this->belongsTo(PermissionSlip::class, 'permission_slip_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('announcements')
            ->logOnly(['permission_slip_id', 'student_id', 'guardian_id', 'agreed', 'ledger_entry_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['agreed' => 'boolean', 'created_at' => 'immutable_datetime'];
    }
}
