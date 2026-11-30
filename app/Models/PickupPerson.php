<?php

namespace App\Models;

use App\Enums\PickupPersonKind;
use App\Enums\PickupPersonStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Someone a guardian has authorised to collect some of their children (SPEC section 11).
 * Never deleted: removal sets status "removed". The PIN and confirmation code are only hashes.
 *
 * @property int $id
 * @property int $guardian_id Who registered them.
 * @property string $name
 * @property string $phone +233XXXXXXXXX
 * @property string $relationship
 * @property PickupPersonKind $kind
 * @property string|null $vehicle_type
 * @property string|null $vehicle_plate
 * @property string|null $photo_path
 * @property string|null $photo_mime
 * @property PickupPersonStatus $status
 * @property string|null $confirm_code_hash
 * @property CarbonImmutable|null $confirm_expires_at
 * @property int $confirm_attempts
 * @property string|null $pin_hash
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $verified_at
 * @property int|null $verified_by
 * @property CarbonImmutable|null $removed_at
 * @property int|null $removed_by
 * @property-read Guardian $guardian
 * @property-read Collection<int, PickupPersonStudent> $links
 */
class PickupPerson extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    protected $table = 'pickup_persons';

    /** @var list<string> */
    protected $fillable = ['guardian_id', 'name', 'phone', 'relationship', 'kind', 'vehicle_type', 'vehicle_plate', 'photo_path', 'photo_mime', 'status'];

    /** @var list<string> */
    protected $hidden = ['confirm_code_hash', 'pin_hash'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Pickup persons are never deleted; they are removed.'));
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class)->withTrashed();
    }

    /**
     * @return HasMany<PickupPersonStudent, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(PickupPersonStudent::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', PickupPersonStatus::Active->value);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('pickup')
            ->logOnly(['guardian_id', 'name', 'phone', 'relationship', 'kind', 'vehicle_plate', 'status', 'verified_at', 'removed_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PickupPersonKind::class,
            'status' => PickupPersonStatus::class,
            'confirm_expires_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }
}
