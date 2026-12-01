<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many periods a week a subject gets in a class (timetable step 2), the same for each of
 * the class's streams.
 *
 * @property int $id
 * @property int $school_class_id
 * @property int $subject_id
 * @property int $periods
 * @property-read SchoolClass $schoolClass
 * @property-read Subject $subject
 */
class PeriodTarget extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['school_class_id', 'subject_id', 'periods'];

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    protected function casts(): array
    {
        return ['periods' => 'integer'];
    }
}
