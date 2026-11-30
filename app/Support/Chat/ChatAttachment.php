<?php

namespace App\Support\Chat;

use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Support\Files\PrivateFile;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chat attachments: one photo or PDF per message (PrivateFile's rules), kept under
 * chat/{school}/{thread}/ and served only to the two sides of the thread or a logged review.
 */
final class ChatAttachment
{
    public const DISK = PrivateFile::DISK;

    public const MAX_BYTES = PrivateFile::MAX_BYTES;

    /**
     * @return array{attachment_path: string, attachment_name: string, attachment_mime: string, attachment_size: int}
     */
    public static function store(ChatThread $thread, UploadedFile $file): array
    {
        $stored = PrivateFile::store("chat/{$thread->school_id}/{$thread->id}", $file);

        return [
            'attachment_path' => $stored['path'],
            'attachment_name' => $stored['name'],
            'attachment_mime' => $stored['mime'],
            'attachment_size' => $stored['size'],
        ];
    }

    public static function response(ChatMessage $message): Response
    {
        return PrivateFile::response($message->attachment_path, $message->attachment_name, $message->attachment_mime);
    }
}
