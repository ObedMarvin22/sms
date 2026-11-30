<?php

namespace App\Models;

use App\Enums\ChatSide;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One message in a chat thread. Never edited or deleted (safeguarding): the model refuses both.
 *
 * @property int $id
 * @property int $chat_thread_id
 * @property ChatSide $sender
 * @property int $sent_by
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property-read ChatThread $thread
 */
class ChatMessage extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    public const MAX_LENGTH = 2000;

    /** @var list<string> */
    protected $fillable = ['chat_thread_id', 'sender', 'sent_by', 'body'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Chat messages are never edited.'));
        static::deleting(fn () => throw new LogicException('Chat messages are never deleted.'));
    }

    /**
     * @return BelongsTo<ChatThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(ChatThread::class, 'chat_thread_id');
    }

    /**
     * Whether the other side has seen this message (its read mark has reached it).
     */
    public function isSeenIn(ChatThread $thread): bool
    {
        return $thread->readIdOf($this->sender->other()) >= $this->id;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sender' => ChatSide::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
