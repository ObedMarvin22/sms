<?php

namespace App\Actions\Hr;

use App\Enums\StaffDocumentKind;
use App\Models\Staff;
use App\Models\StaffDocument;
use App\Models\User;
use App\Support\Files\PrivateFile;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Documents in a staff file (Sprint 14, step 2; Obed's choice E): staff who manage HR add a
 * PDF or photo up to 5 MB (a contract, certificate or teaching licence) with an optional expiry
 * date, and remove one. Both are logged.
 */
class StaffDocuments
{
    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @param  array{kind?: string, label?: string, expires_on?: string|null}  $data
     */
    public function add(User $by, Staff $staff, array $data, ?UploadedFile $file): StaffDocument
    {
        SaveStaffFile::authorize($by);
        $kind = StaffDocumentKind::tryFrom((string) ($data['kind'] ?? '')) ?? throw ValidationException::withMessages(['kind' => 'Choose what the document is.']);
        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            $label = $kind->label();
        }
        if (mb_strlen($label) > 120) {
            throw ValidationException::withMessages(['label' => 'Keep the name under 120 characters.']);
        }
        $expires = trim((string) ($data['expires_on'] ?? ''));
        if ($expires !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) !== 1) {
            throw ValidationException::withMessages(['expires_on' => 'Enter a date, or leave it empty.']);
        }
        if ($file === null) {
            throw ValidationException::withMessages(['file' => 'Choose the PDF or photo to add.']);
        }
        $stored = PrivateFile::store("staff/{$this->currentSchool->require()->id}/{$staff->id}", $file);

        $document = StaffDocument::create([
            'staff_id' => $staff->id, 'kind' => $kind, 'label' => $label,
            'path' => $stored['path'], 'original_name' => $stored['name'], 'mime' => $stored['mime'], 'size' => $stored['size'],
            'expires_on' => $expires === '' ? null : CarbonImmutable::parse($expires), 'uploaded_by' => $by->id,
        ]);
        activity('staff')->performedOn($staff)->causedBy($by)->event('document_added')
            ->withProperties(['document_id' => $document->id, 'kind' => $kind->value, 'label' => $label, 'expires_on' => $expires ?: null])->log('document added');

        return $document;
    }

    public function remove(User $by, StaffDocument $document): void
    {
        SaveStaffFile::authorize($by);
        activity('staff')->performedOn($document->staff)->causedBy($by)->event('document_removed')
            ->withProperties(['document_id' => $document->id, 'kind' => $document->kind->value, 'label' => $document->label])->log('document removed');
        Storage::disk(PrivateFile::DISK)->delete($document->path);
        $document->delete();
    }
}
