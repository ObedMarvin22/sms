<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A pickup person's permission for one child: permanent (no dates) or from/until set dates.
 *
 * @property int $id
 * @property int $pickup_person_id
 * @property int $student_id
 * @property CarbonImmutable|null $valid_from
 * @property CarbonImmutable|null $valid_until
 * @property-read PickupPerson $person
 * @property-read Student $student
 */
class PickupPersonStudent extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    protected $table = 'pickup_person_student';

    /** @var list<string> */
    protected $fillable = ['pickup_person_id', 'student_id', 'valid_from', 'valid_until'];

    /**
     * @return BelongsTo<PickupPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(PickupPerson::class, 'pickup_person_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function isPermanent(): bool
    {
        return $this->valid_from === null && $this->valid_until === null;
    }

    /**
     * Valid on the day.
     *
     * @param  Builder<self>  $query
     */
    public function scopeValidOn(Builder $query, CarbonImmutable $day): void
    {
        $date = $day->toDateString();
        $query->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $date));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pickup')
            ->logOnly(['pickup_person_id', 'student_id', 'valid_from', 'valid_until'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valid_from' => 'immutable_date',
            'valid_until' => 'immutable_date',
        ];
    }
}
