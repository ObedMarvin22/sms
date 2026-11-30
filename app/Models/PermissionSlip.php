<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A permission slip for some streams: an excursion or activity parents agree to, maybe with a
 * cost. Withdrawn, never deleted.
 *
 * @property int $id
 * @property string $title
 * @property string $details
 * @property list<int> $stream_ids
 * @property CarbonImmutable $answer_by
 * @property int|null $cost_pesewas
 * @property int $created_by
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable $created_at
 * @property-read User $creator
 * @property-read Collection<int, PermissionSlipAnswer> $answers
 */
class PermissionSlip extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['title', 'details', 'stream_ids', 'answer_by', 'cost_pesewas', 'created_by'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Permission slips are withdrawn, never deleted.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PermissionSlipAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(PermissionSlipAnswer::class);
    }

    public function isOpen(): bool
    {
        return $this->withdrawn_at === null && ! $this->answer_by->lt(today());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('announcements')
            ->logOnly(['title', 'stream_ids', 'answer_by', 'cost_pesewas', 'withdrawn_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stream_ids' => 'array',
            'answer_by' => 'immutable_date',
            'cost_pesewas' => 'integer',
            'withdrawn_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
