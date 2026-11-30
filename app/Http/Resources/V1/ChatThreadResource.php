<?php

namespace App\Http\Resources\V1;

use App\Enums\ChatSide;
use App\Models\ChatThread;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A conversation as the parent sees it: the child, the teacher (name only), the last message
 * and the unread count when listed, and whether it still takes messages when opened.
 *
 * @mixin ChatThread
 */
class ChatThreadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $lastSender = $this->getAttribute('last_sender');

        return [
            'id' => $this->id,
            'child' => ['id' => $this->student_id, 'name' => $this->student->first_name],
            'teacher' => ['id' => $this->staff_id, 'name' => $this->staff->full_name],
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_message' => $lastSender === null ? null : [
                'body' => (string) $this->getAttribute('last_body'),
                'from_me' => $lastSender === ChatSide::Guardian->value,
            ],
            'unread' => $this->when($this->getAttribute('unread_count') !== null, fn () => (int) $this->getAttribute('unread_count')),
            'open' => $this->when($this->getAttribute('is_open') !== null, fn () => (bool) $this->getAttribute('is_open')),
        ];
    }

    /**
     * "Class teacher", "Mathematics" or "Class teacher, English Language".
     *
     * @param  list<string>  $subjects
     */
    public static function role(bool $classTeacher, array $subjects): string
    {
        return implode(', ', array_merge($classTeacher ? ['Class teacher'] : [], $subjects));
    }
}
