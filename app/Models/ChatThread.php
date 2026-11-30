<?php

namespace App\Models;

use App\Enums\ChatSide;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A private conversation about one child between one guardian and one teacher. Never deleted.
 * Each side's read mark is the id of the last message that side has seen.
 *
 * @property int $id
 * @property int $student_id
 * @property int $guardian_id
 * @property int $staff_id
 * @property CarbonImmutable|null $last_message_at
 * @property int|null $guardian_read_id
 * @property int|null $staff_read_id
 * @property int|null $staff_emailed_id The last parent message the teacher was emailed about.
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read Guardian $guardian
 * @property-read Staff $staff
 */
class ChatThread extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['student_id', 'guardian_id', 'staff_id'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Chat threads are never deleted.'));
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Guardian, $this>
     */
    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    /**
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('id');
    }

    /**
     * Which side this user is on, or null if they are not part of the thread.
     */
    public function sideOf(User $user): ?ChatSide
    {
        if ($this->guardian->user_id !== null && $this->guardian->user_id === $user->id) {
            return ChatSide::Guardian;
        }
        if ($this->staff->user_id !== null && $this->staff->user_id === $user->id) {
            return ChatSide::Staff;
        }

        return null;
    }

    public function readIdOf(ChatSide $side): int
    {
        return (int) $this->getAttribute($side->readColumn());
    }

    /**
     * Messages from the other side that this side has not seen yet.
     */
    public function unreadCountFor(ChatSide $side): int
    {
        return ChatMessage::where('chat_thread_id', $this->id)
            ->where('sender', $side->other()->value)
            ->where('id', '>', $this->readIdOf($side))
            ->count();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_message_at' => 'immutable_datetime',
            'guardian_read_id' => 'integer',
            'staff_read_id' => 'integer',
            'staff_emailed_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
