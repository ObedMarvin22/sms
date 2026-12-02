<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member of staff's sign-in for one day (Sprint 14).
 *
 * @property int $id
 * @property int $staff_id
 * @property CarbonImmutable $date
 * @property CarbonImmutable $signed_in_at
 * @property CarbonImmutable|null $signed_out_at
 * @property bool $late
 * @property string|null $note
 * @property int|null $recorded_by
 * @property-read Staff $staff
 */
class StaffAttendance extends Model
{
    use BelongsToSchool;

    protected $table = 'staff_attendance';

    /** @var list<string> */
    protected $fillable = ['staff_id', 'date', 'signed_in_at', 'signed_out_at', 'late', 'note', 'recorded_by'];

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    protected function casts(): array
    {
        return ['date' => 'immutable_date', 'signed_in_at' => 'immutable_datetime', 'signed_out_at' => 'immutable_datetime', 'late' => 'boolean'];
    }
}
