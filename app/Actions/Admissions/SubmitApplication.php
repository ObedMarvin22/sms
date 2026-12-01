<?php

namespace App\Actions\Admissions;

use App\Actions\Students\Enrolments;
use App\Enums\ApplicationStatus;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Enums\SchoolLevel;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\AdmissionIntake;
use App\Models\Programme;
use App\Support\Files\PrivateFile;
use App\Support\Phone;
use App\Support\Students\AdmissionNumberFormat;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sends a parent's application (online admissions, step 2). The class must be open, the phone
 * confirmed by SMS code, every document the school asks for attached, and the hidden trap field
 * empty. Returns the application and its tracking key, which is shown to the parent once.
 */
class SubmitApplication
{
    public const MAX_PER_VISITOR_HOUR = 5;

    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, UploadedFile|null>  $files  document number (as in the intake's list) => file
     * @return array{application: AdmissionApplication, key: string}
     */
    public function handle(array $input, array $files, string $visitor): array
    {
        $school = $this->currentSchool->require();

        // A field only robots fill in.
        if (trim((string) ($input['website'] ?? '')) !== '') {
            throw ValidationException::withMessages(['form' => 'Something went wrong. Please try again.']);
        }
        $limit = "admission-submit:{$school->id}:{$visitor}";
        if (RateLimiter::tooManyAttempts($limit, self::MAX_PER_VISITOR_HOUR)) {
            throw ValidationException::withMessages(['form' => 'Too many applications from this device. Try again later or contact the school.']);
        }

        $intake = AdmissionIntake::with('schoolClass')->find((int) ($input['admission_intake_id'] ?? 0));
        if ($intake === null || ! $intake->isOpen()) {
            throw ValidationException::withMessages(['admission_intake_id' => 'Applications for that class are closed.']);
        }

        $data = $this->details($input, $intake);
        if (! ApplicationCode::isVerified($school->id, $data['phone'])) {
            throw ValidationException::withMessages(['code' => 'Confirm your phone number with the SMS code first.']);
        }
        foreach ($intake->documents as $i => $label) {
            if (! ($files[$i] ?? null) instanceof UploadedFile) {
                throw ValidationException::withMessages(["documents.{$i}" => "Attach the {$label}."]);
            }
        }

        // Files first (they are checked as they are stored); removed again if saving fails.
        $stored = [];
        try {
            foreach ($intake->documents as $i => $label) {
                /** @var UploadedFile $file */
                $file = $files[$i];
                $stored[] = ['label' => $label, ...PrivateFile::store("schools/{$school->id}/admissions", $file, "documents.{$i}")];
            }

            $key = Str::random(40);
            $application = DB::transaction(function () use ($school, $intake, $data, $stored, $key): AdmissionApplication {
                // The intake row is the counter's lock, so two parents never get one reference.
                AdmissionIntake::whereKey($intake->id)->lockForUpdate()->firstOrFail();
                $year = substr($intake->entry_year, 0, 4);
                $prefix = AdmissionNumberFormat::for($school)->prefix;
                $number = AdmissionApplication::where('reference', 'like', "{$prefix}-APP-{$year}-%")->count() + 1;

                $application = AdmissionApplication::create([
                    ...$data,
                    'admission_intake_id' => $intake->id,
                    'reference' => sprintf('%s-APP-%s-%04d', $prefix, $year, $number),
                    'tracking_hash' => hash('sha256', $key),
                    'status' => ApplicationStatus::Submitted,
                    'fee' => $intake->fee,
                    'phone_verified_at' => now(),
                    'submitted_at' => now(),
                ]);
                foreach ($stored as $file) {
                    AdmissionDocument::create(['admission_application_id' => $application->id, 'label' => $file['label'],
                        'path' => $file['path'], 'original_name' => $file['name'], 'mime' => $file['mime'], 'size' => $file['size']]);
                }

                return $application;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $file) {
                Storage::disk(PrivateFile::DISK)->delete($file['path']);
            }
            throw $e;
        }

        RateLimiter::hit($limit, 3600);

        return ['application' => $application, 'key' => $key];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function details(array $input, AdmissionIntake $intake): array
    {
        $text = function (string $field, int $max, bool $required, string $what) use ($input): ?string {
            $value = trim((string) ($input[$field] ?? ''));
            if ($required && $value === '') {
                throw ValidationException::withMessages([$field => "Enter {$what}."]);
            }
            if (mb_strlen($value) > $max) {
                throw ValidationException::withMessages([$field => "Keep {$what} under {$max} characters."]);
            }

            return $value === '' ? null : $value;
        };

        $born = Enrolments::date((string) ($input['date_of_birth'] ?? '') ?: 'missing', 'date_of_birth');
        $today = CarbonImmutable::today();
        if ($born->gt($today->subYear()) || $born->lt($today->subYears(25))) {
            throw ValidationException::withMessages(['date_of_birth' => 'Check the date of birth.']);
        }
        $gender = Gender::tryFrom((string) ($input['gender'] ?? '')) ?? throw ValidationException::withMessages(['gender' => 'Choose girl or boy.']);
        $relationship = GuardianRelationship::tryFrom((string) ($input['relationship'] ?? ''))
            ?? throw ValidationException::withMessages(['relationship' => 'Choose how you are related to the child.']);
        $phone = Phone::normalise((string) ($input['phone'] ?? '')) ?? throw ValidationException::withMessages(['phone' => 'Enter a Ghana phone number, like 024 412 3456.']);
        $email = $text('email', 150, false, 'the email');
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Enter a real email address, or leave it empty.']);
        }

        $programme = null;
        if ($intake->schoolClass->level === SchoolLevel::Shs) {
            $programme = Programme::find((int) ($input['programme_id'] ?? 0)) ?? throw ValidationException::withMessages(['programme_id' => 'Choose the programme your child wants to study.']);
        }

        return [
            'first_name' => $text('first_name', 100, true, 'the child\'s first name'),
            'last_name' => $text('last_name', 100, true, 'the child\'s surname'),
            'other_names' => $text('other_names', 100, false, 'other names'),
            'date_of_birth' => $born,
            'gender' => $gender,
            'previous_school' => $text('previous_school', 150, false, 'the previous school'),
            'programme_id' => $programme?->id,
            'guardian_name' => $text('guardian_name', 150, true, 'your name'),
            'relationship' => $relationship,
            'phone' => $phone,
            'email' => $email,
            'address' => $text('address', 255, false, 'the address'),
        ];
    }
}
