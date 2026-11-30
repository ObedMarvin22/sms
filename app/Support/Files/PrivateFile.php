<?php

namespace App\Support\Files;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * A photo (JPEG, PNG, WebP) or PDF up to 5 MB on the private disk: chat attachments, homework
 * files and (Sprint 8) pickup photos. The type is read from the file's own bytes, never its
 * name. Stored with a random name in the caller's folder; only ever served by a controller
 * that has checked who is asking.
 */
final class PrivateFile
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

    /** @var array<string, string> */
    public const IMAGES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Checks and stores the file in $folder. $field names the form field for errors; $types
     * narrows what is accepted (e.g. photos only).
     *
     * @param  array<string, string>  $types
     * @return array{path: string, name: string, mime: string, size: int}
     */
    public static function store(string $folder, UploadedFile $file, string $field = 'file', array $types = self::TYPES): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([$field => 'The file did not upload. Please try again.']);
        }

        $realPath = $file->getRealPath();
        $mime = $realPath === false ? '' : (string) (new finfo(FILEINFO_MIME_TYPE))->file($realPath);
        $extension = $types[$mime] ?? null;
        if ($extension === null) {
            throw ValidationException::withMessages([$field => $types === self::IMAGES
                ? 'Send a photo (JPEG, PNG or WebP).'
                : 'Send a photo (JPEG, PNG or WebP) or a PDF. Videos and other files cannot be sent.']);
        }

        $size = (int) $file->getSize();
        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'The file is larger than 5 MB. Send a smaller one.']);
        }

        $path = $file->storeAs($folder, Str::random(40).'.'.$extension, self::DISK);
        if ($path === false) {
            throw ValidationException::withMessages([$field => 'The file could not be saved. Please try again.']);
        }

        return ['path' => $path, 'name' => self::cleanName($file->getClientOriginalName(), $extension), 'mime' => $mime, 'size' => $size];
    }

    /**
     * The file as a download (PDFs) or inline (photos), with a safe name.
     */
    public static function response(?string $path, ?string $name, ?string $mime): Response
    {
        $disk = Storage::disk(self::DISK);
        abort_if($path === null || ! $disk->exists($path), 404);

        $inline = str_starts_with((string) $mime, 'image/');

        return $disk->response($path, $name, [
            'Content-Type' => (string) $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ], $inline ? 'inline' : 'attachment');
    }

    /**
     * The name shown to people: the uploaded name without path or odd characters.
     */
    private static function cleanName(string $original, string $extension): string
    {
        $base = pathinfo($original, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^\pL\pN _().-]+/u', '', $base));
        $base = mb_substr($base === '' ? 'attachment' : $base, 0, 100);

        return $base.'.'.$extension;
    }
}
