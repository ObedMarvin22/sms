<?php

/*
| Helpers shared by the admissions test files (loaded with require_once, so declared once).
*/

use App\Enums\ApplicationStatus;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionIntake;
use Illuminate\Support\Facades\Storage;

/**
 * An application as SubmitApplication leaves it (a confirmed phone, a document on the private disk).
 *
 * @param  array<string, mixed>  $data
 */
function admissionApplication(AdmissionIntake $intake, string $first = 'Abena', array $data = []): AdmissionApplication
{
    static $n = 0; // counts on across tests; references only need to differ
    $n++;
    $reference = sprintf('GA-APP-2027-%04d', $n);
    $application = AdmissionApplication::create([
        // The tracking key is "key-" and the reference, so a test can open the parent's page.
        'admission_intake_id' => $intake->id, 'reference' => $reference, 'tracking_hash' => hash('sha256', "key-{$reference}"),
        'status' => ApplicationStatus::Submitted, 'first_name' => $first, 'last_name' => 'Mensah', 'date_of_birth' => '2021-03-14',
        'gender' => 'female', 'guardian_name' => "{$first}'s mother", 'relationship' => 'mother', 'phone' => sprintf('+23324400%04d', $n),
        'email' => strtolower($first).'@example.com', 'fee' => $intake->fee, 'phone_verified_at' => now(), 'submitted_at' => now(), ...$data,
    ]);
    Storage::disk('local')->put("schools/{$intake->school_id}/admissions/doc-{$n}.pdf", '%PDF-1.4 test');
    AdmissionDocument::create(['admission_application_id' => $application->id, 'label' => 'Birth certificate', 'path' => "schools/{$intake->school_id}/admissions/doc-{$n}.pdf",
        'original_name' => 'birth-certificate.pdf', 'mime' => 'application/pdf', 'size' => 13]);

    return $application;
}
