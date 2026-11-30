<?php

namespace App\Http\Resources\V1;

use App\Models\Homework;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A homework item for the parent app. The teacher is named; their contact details are not.
 *
 * @mixin Homework
 */
class HomeworkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject->name,
            'title' => $this->title,
            'details' => $this->details,
            'due_on' => $this->due_on?->toDateString(),
            'set_on' => $this->created_at->toIso8601String(),
            'teacher' => $this->setter->name,
            'new' => (bool) $this->getAttribute('is_new'),
            'attachment' => $this->attachmentKind() === null ? null : [
                'kind' => $this->attachmentKind(),
                'name' => $this->attachment_name,
                'size' => $this->attachment_size,
            ],
        ];
    }
}
