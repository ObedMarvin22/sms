<?php

namespace App\Http\Controllers;

use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Support\Files\PrivateFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * An applicant's uploaded document (online admissions), for staff who review applications. Found
 * through the application, in this school only; a removed file (after 12 months) is a 404.
 */
class AdmissionDocumentController extends Controller
{
    public function __invoke(AdmissionApplication $application, int $document): Response
    {
        $file = AdmissionDocument::where('admission_application_id', $application->id)->findOrFail($document);

        return PrivateFile::response($file->path, $file->original_name, $file->mime);
    }
}
