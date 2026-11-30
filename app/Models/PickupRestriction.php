<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Someone who must not collect a child (SPEC section 11). Set and lifted only by heads and
 * administrators; parents never see or change it. Never deleted.
 *
 * @property int $id
 * @property int $student_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $description
 * @property string $reason
 * @property string|null $photo_path
 * @property string|null $photo_mime
 * @property int $set_by
 * @property CarbonImmutable|null $lifted_at
 * @property int|null $lifted_by
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read User $setter
 */
class PickupRestriction extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['student_id', 'name', 'phone', 'description', 'reason', 'photo_path', 'photo_mime', 'set_by'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Pickup restrictions are never deleted; they are lifted.'));
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeInForce(Builder $query): void
    {
        $query->whereNull('lifted_at');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pickup')
            ->logOnly(['student_id', 'name', 'phone', 'description', 'reason', 'set_by', 'lifted_at', 'lifted_by'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lifted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
