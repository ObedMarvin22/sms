<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Someone the school calls about a child in an emergency when the guardians cannot be reached.
 *
 * @property int $id
 * @property int $student_id
 * @property string $name
 * @property string $phone
 * @property string $relationship
 * @property int $position
 * @property-read Student $student
 */
class EmergencyContact extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['student_id', 'name', 'phone', 'relationship', 'position'];

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('students')->logOnly(['student_id', 'name', 'phone', 'relationship'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
