<?php

namespace App\Actions\Admissions;

use App\Enums\ApplicationStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Support\Files\PrivateFile;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps applicants' documents only as long as needed (Obed's choice E): 12 months after an
 * application was declined or withdrawn, its uploaded files are deleted and the document rows
 * marked removed. The application itself stays as a bare record (who applied, when, outcome).
 * Admitted children's documents stay with their application.
 */
class CleanUpApplications
{
    public const MONTHS = 12;

    /**
     * @return int documents removed
     */
    public function handle(): int
    {
        $cutoff = now()->subMonths(self::MONTHS);
        $ids = AdmissionApplication::whereIn('status', [ApplicationStatus::Declined->value, ApplicationStatus::Withdrawn->value])
            ->where(fn ($q) => $q->where('status_changed_at', '<', $cutoff)->orWhere(fn ($q) => $q->whereNull('status_changed_at')->where('submitted_at', '<', $cutoff)))
            ->pluck('id');

        $removed = 0;
        AdmissionDocument::whereIn('admission_application_id', $ids)->whereNotNull('path')->chunkById(200, function ($documents) use (&$removed): void {
            foreach ($documents as $document) {
                Storage::disk(PrivateFile::DISK)->delete((string) $document->path);
                $document->forceFill(['path' => null])->save();
                $removed++;
            }
        });

        if ($removed > 0) {
            activity('admissions')->event('documents_removed')->withProperties(['documents' => $removed, 'applications' => $ids->count()])
                ->log("{$removed} documents of old declined or withdrawn applications removed");
        }

        return $removed;
    }
}
