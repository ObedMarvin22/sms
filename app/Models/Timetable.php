<?php

namespace App\Models;

use App\Enums\TimetableStatus;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A term's timetable (Sprint 10): a draft while it is built, then published.
 *
 * @property int $id
 * @property int $term_id
 * @property TimetableStatus $status
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by
 * @property-read Term $term
 * @property-read Collection<int, TimetableLesson> $lessons
 */
class Timetable extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['term_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return HasMany<TimetableLesson, $this>
     */
    public function lessons(): HasMany
    {
        return $this->hasMany(TimetableLesson::class);
    }

    public function isPublished(): bool
    {
        return $this->status === TimetableStatus::Published;
    }

    protected function casts(): array
    {
        return ['status' => TimetableStatus::class, 'published_at' => 'immutable_datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('timetable')->logOnly(['status', 'published_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
