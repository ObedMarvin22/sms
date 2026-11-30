<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A one-time substitute for one day (SPEC section 11). The code is only a hash. Never deleted.
 *
 * @property int $id
 * @property int $guardian_id
 * @property string $name
 * @property string $phone
 * @property string $relationship
 * @property string|null $photo_path
 * @property string|null $photo_mime
 * @property CarbonImmutable $pickup_on
 * @property string $code_hash
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable $created_at
 * @property-read Guardian $guardian
 * @property-read Collection<int, Student> $students
 */
class OneTimePickup extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['guardian_id', 'name', 'phone', 'relationship', 'photo_path', 'photo_mime', 'pickup_on'];

    /** @var list<string> */
    protected $hidden = ['code_hash'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('One-time pickups are never deleted; they are cancelled.'));
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class)->withTrashed();
    }

    /**
     * Through the school-owned pivot model, so links get school_id.
     *
     * @return BelongsToMany<Student, $this, OneTimePickupStudent>
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'one_time_pickup_student')->using(OneTimePickupStudent::class)->withTimestamps();
    }

    /**
     * Still usable on the day: not used and not cancelled.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpenOn(Builder $query, CarbonImmutable $day): void
    {
        $query->whereDate('pickup_on', $day->toDateString())->whereNull('used_at')->whereNull('cancelled_at');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pickup')
            ->logOnly(['guardian_id', 'name', 'phone', 'relationship', 'pickup_on', 'used_at', 'cancelled_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pickup_on' => 'immutable_date',
            'used_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
