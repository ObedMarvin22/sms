<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A teacher's place and blocked slots for one PTA meeting (Sprint 12, step 2).
 *
 * @property int $id
 * @property int $pta_meeting_id
 * @property int $staff_id
 * @property string|null $location e.g. "Primary 4A classroom"
 * @property list<string> $blocked slot starts the teacher is not available, "HH:MM"
 * @property-read Staff $staff
 */
class PtaMeetingTeacher extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['pta_meeting_id', 'staff_id', 'location', 'blocked'];

    /** @var array<string, mixed> */
    protected $attributes = ['blocked' => '[]'];

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    protected function casts(): array
    {
        return ['blocked' => 'array'];
    }
}
