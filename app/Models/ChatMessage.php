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
 * @property string $body Empty when the message is only an attachment.
 * @property string|null $attachment_path On the private disk (ChatAttachment).
 * @property string|null $attachment_name
 * @property string|null $attachment_mime
 * @property int|null $attachment_size Bytes.
 * @property bool $urgent A teacher's urgent message: an SMS follows if it stays unread.
 * @property CarbonImmutable|null $sms_sent_at
 * @property CarbonImmutable $created_at
 * @property-read ChatThread $thread
 */
class ChatMessage extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    public const MAX_LENGTH = 2000;

    /** @var list<string> */
    protected $fillable = ['chat_thread_id', 'sender', 'sent_by', 'body', 'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size', 'urgent'];

    protected static function booted(): void
    {
        // Never edited: only the record that the urgent SMS went may be added later.
        static::updating(function (ChatMessage $message): void {
            if (array_keys($message->getDirty()) !== ['sms_sent_at']) {
                throw new LogicException('Chat messages are never edited.');
            }
        });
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
     * "image" or "pdf" for an attachment, or null.
     */
    public function attachmentKind(): ?string
    {
        return match (true) {
            $this->attachment_path === null => null,
            str_starts_with((string) $this->attachment_mime, 'image/') => 'image',
            default => 'pdf',
        };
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
            'attachment_size' => 'integer',
            'urgent' => 'boolean',
            'sms_sent_at' => 'immutable_datetime',
        ];
    }
}
