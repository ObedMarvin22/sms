<?php

namespace App\Http\Controllers;

use App\Models\SchoolDocument;
use App\Support\Files\PrivateFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * A school document's file for staff (announcements.send, checked by the route).
 */
class SchoolDocumentFileController extends Controller
{
    public function __invoke(int $document): Response
    {
        $found = SchoolDocument::findOrFail($document);

        return PrivateFile::response($found->file_path, $found->file_name, $found->file_mime);
    }
}
