<?php

namespace App\Support\Chat;

use App\Models\ChatMessage;
use App\Models\ChatThread;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chat attachments: photos (JPEG, PNG, WebP) and PDFs up to 5 MB, no video. The type is read
 * from the file's contents, not its name. Files live on the private disk under
 * chat/{school}/{thread}/ with a random name, and are only ever served through a controller
 * that has checked the viewer is part of the thread.
 */
final class ChatAttachment
{
    public const DISK = 'local';

    public const MAX_BYTES = 5 * 1024 * 1024;

    /** @var array<string, string> mime => extension */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /**
     * Checks the file and stores it for the thread.
     *
     * @return array{attachment_path: string, attachment_name: string, attachment_mime: string, attachment_size: int}
     */
    public static function store(ChatThread $thread, UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages(['file' => 'The file did not upload. Please try again.']);
        }

        // From the file's own bytes: the name and the browser's claimed type are not trusted.
        $realPath = $file->getRealPath();
        $mime = $realPath === false ? '' : (string) (new finfo(FILEINFO_MIME_TYPE))->file($realPath);
        $extension = self::TYPES[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages(['file' => 'Send a photo (JPEG, PNG or WebP) or a PDF. Videos and other files cannot be sent.']);
        }

        $size = (int) $file->getSize();
        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'The file is larger than 5 MB. Send a smaller photo or PDF.']);
        }

        $path = $file->storeAs("chat/{$thread->school_id}/{$thread->id}", Str::random(40).'.'.$extension, self::DISK);
        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be saved. Please try again.']);
        }

        return [
            'attachment_path' => $path,
            'attachment_name' => self::cleanName($file->getClientOriginalName(), $extension),
            'attachment_mime' => $mime,
            'attachment_size' => $size,
        ];
    }

    /**
     * The file as a download (PDFs) or inline (photos), with a safe name.
     */
    public static function response(ChatMessage $message): Response
    {
        $disk = Storage::disk(self::DISK);
        abort_if($message->attachment_path === null || ! $disk->exists($message->attachment_path), 404);

        $inline = str_starts_with((string) $message->attachment_mime, 'image/');

        return $disk->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => (string) $message->attachment_mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    /**
     * The name shown to the other side: the uploaded name without path or odd characters.
     */
    private static function cleanName(string $original, string $extension): string
    {
        $base = pathinfo($original, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^\pL\pN _().-]+/u', '', $base));
        $base = mb_substr($base === '' ? 'attachment' : $base, 0, 100);

        return $base.'.'.$extension;
    }
}
