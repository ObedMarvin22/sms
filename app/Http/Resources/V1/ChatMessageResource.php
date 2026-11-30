<?php

namespace App\Http\Resources\V1;

use App\Enums\ChatSide;
use App\Models\ChatMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One chat message for the parent app. from_me is true for the guardian's side.
 *
 * @mixin ChatMessage
 */
class ChatMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'from_me' => $this->sender === ChatSide::Guardian,
            'sent_at' => $this->created_at->toIso8601String(),
            // Fetched with the parent's token from messages/{thread}/attachments/{id}.
            'attachment' => $this->attachmentKind() === null ? null : [
                'kind' => $this->attachmentKind(),
                'name' => $this->attachment_name,
                'size' => $this->attachment_size,
            ],
        ];
    }
}
