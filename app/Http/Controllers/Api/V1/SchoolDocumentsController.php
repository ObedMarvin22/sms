<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Announcements\PublishDocument;
use App\Models\SchoolClass;
use App\Models\SchoolDocument;
use App\Support\Files\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * School documents in the parent app: the list for the family's children's classes, and each file.
 */
class SchoolDocumentsController extends ParentController
{
    public function index(Request $request): JsonResponse
    {
        $documents = PublishDocument::forGuardian($this->guardian($request))->get();
        $classNames = SchoolClass::pluck('name', 'id');

        return response()->json(['data' => $documents->map(fn (SchoolDocument $d) => [
            'id' => $d->id,
            'title' => $d->title,
            'description' => $d->description,
            'kind' => str_starts_with($d->file_mime, 'image/') ? 'image' : 'pdf',
            'file_name' => $d->file_name,
            'size' => $d->file_size,
            'for' => $d->school_class_ids === null ? 'Whole school' : collect($d->school_class_ids)->map(fn ($id) => $classNames[$id] ?? null)->filter()->join(', '),
            'published_at' => $d->created_at->toIso8601String(),
        ])->values()]);
    }

    public function file(Request $request, int $document): Response
    {
        $found = PublishDocument::forGuardian($this->guardian($request))->findOrFail($document);

        return PrivateFile::response($found->file_path, $found->file_name, $found->file_mime);
    }
}
