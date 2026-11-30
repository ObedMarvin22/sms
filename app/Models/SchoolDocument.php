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
 * A document for parents (booklist, rules, uniform list), for the whole school or some classes.
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property string $file_path
 * @property string $file_name
 * @property string $file_mime
 * @property int $file_size
 * @property list<int>|null $school_class_ids Null: the whole school.
 * @property int $uploaded_by
 * @property CarbonImmutable|null $withdrawn_at
 * @property CarbonImmutable $created_at
 * @property-read User $uploader
 */
class SchoolDocument extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['title', 'description', 'file_path', 'file_name', 'file_mime', 'file_size', 'school_class_ids', 'uploaded_by'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('School documents are withdrawn, never deleted.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('withdrawn_at');
    }

    /**
     * Documents for the whole school or any of these classes.
     *
     * @param  Builder<self>  $query
     * @param  list<int>  $classIds
     */
    public function scopeForClasses(Builder $query, array $classIds): void
    {
        $query->where(function (Builder $q) use ($classIds): void {
            $q->whereNull('school_class_ids');
            foreach ($classIds as $id) {
                $q->orWhereJsonContains('school_class_ids', $id);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('announcements')->logOnly(['title', 'school_class_ids', 'withdrawn_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'school_class_ids' => 'array',
            'file_size' => 'integer',
            'withdrawn_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
