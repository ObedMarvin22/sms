<?php

namespace App\Http\Controllers;

use App\Actions\Hr\StaffFileAccess;
use App\Models\Staff;
use App\Models\StaffDocument;
use App\Models\User;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens a document from a staff file (Sprint 14): only for staff who manage HR and the person
 * themself (the same rule as private details).
 */
class StaffDocumentController extends Controller
{
    public function __invoke(Request $request, int $staff, int $document): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $owner = Staff::findOrFail($staff);
        abort_unless(StaffFileAccess::canSeePrivate($user, $owner), 403);
        $file = StaffDocument::where('staff_id', $owner->id)->findOrFail($document);

        return PrivateFile::response($file->path, $file->original_name, $file->mime);
    }
}
