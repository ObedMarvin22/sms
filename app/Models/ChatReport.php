<?php

namespace App\Models;

use App\Enums\ChatSide;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A report on a chat thread by the guardian or the teacher. While open, heads and administrators
 * may review the thread. Never deleted.
 *
 * @property int $id
 * @property int $chat_thread_id
 * @property ChatSide $side
 * @property int $reported_by
 * @property string $reason
 * @property CarbonImmutable|null $resolved_at
 * @property int|null $resolved_by
 * @property string|null $resolution
 * @property CarbonImmutable $created_at
 * @property-read ChatThread $thread
 * @property-read User $reporter
 * @property-read User|null $resolver
 */
class ChatReport extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['chat_thread_id', 'side', 'reported_by', 'reason'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Chat reports are never deleted.'));
    }

    /**
     * @return BelongsTo<ChatThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ChatThread::class, 'chat_thread_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('chat')
            ->logOnly(['chat_thread_id', 'side', 'reported_by', 'resolved_at', 'resolved_by'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'side' => ChatSide::class,
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
