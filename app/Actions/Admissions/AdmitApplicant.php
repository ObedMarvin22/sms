<?php

namespace App\Actions\Admissions;

use App\Actions\Guardians\AddGuardian;
use App\Actions\Guardians\LinkGuardian;
use App\Actions\Students\AdmitStudent;
use App\Enums\ApplicationStatus;
use App\Enums\GuardianAccess;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\Guardian;
use App\Models\Stream;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admits an applicant whose parent accepted the place (online admissions, step 5): the student
 * (with the school's usual admission number), enrolled in the chosen stream of the class they
 * applied for, and the applying parent as a guardian with full access. A parent already on file
 * (a brother or sister at the school) is linked, not added twice. Then the parent signs up to the
 * parent app with "Get started" on the same phone. Once only.
 *
 * Only for an application whose entry year is the current academic year: admitting adds the
 * child to this year's registers and bills, so next September's intake waits until then.
 */
class AdmitApplicant
{
    public function __construct(private AdmitStudent $admitStudent, private AddGuardian $addGuardian, private LinkGuardian $linkGuardian) {}

    public function handle(User $by, AdmissionApplication $application, Stream $stream): Student
    {
        SaveIntake::authorize($by);

        return DB::transaction(function () use ($by, $application, $stream): Student {
            $application = AdmissionApplication::with('intake.schoolClass')->whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($application->status !== ApplicationStatus::Accepted || $application->student_id !== null) {
                throw ValidationException::withMessages(['admit' => $application->status === ApplicationStatus::Admitted
                    ? 'This child is already admitted.'
                    : 'Admit once the parent has accepted the place.']);
            }
            self::assertYear($application);
            if ($stream->school_class_id !== $application->intake->school_class_id) {
                throw ValidationException::withMessages(['stream_id' => "Choose a stream of {$application->intake->schoolClass->name}."]);
            }

            $student = $this->admitStudent->handle([
                'first_name' => $application->first_name, 'last_name' => $application->last_name, 'other_names' => $application->other_names,
                'gender' => $application->gender->value, 'date_of_birth' => $application->date_of_birth->toDateString(),
                'stream_id' => $stream->id, 'programme_id' => $application->programme_id ?? '', 'admitted_on' => CarbonImmutable::today()->toDateString(),
            ]);

            $link = ['relationship' => $application->relationship->value, 'access_level' => GuardianAccess::Full->value, 'can_pick_up' => true];
            $existing = Guardian::where('phone', $application->phone)->first();
            $existing !== null
                ? $this->linkGuardian->handle($student, $existing, $link)
                : $this->addGuardian->handle($student, ['name' => $application->guardian_name, 'phone' => $application->phone,
                    'email' => $application->email, 'address' => $application->address, ...$link]);

            $application->forceFill(['status' => ApplicationStatus::Admitted, 'student_id' => $student->id, 'status_changed_at' => now(), 'status_changed_by' => $by->id])->save();
            activity('admissions')->performedOn($application)->causedBy($by)->event('admitted')
                ->withProperties(['student_id' => $student->id, 'admission_number' => $student->admission_number, 'stream_id' => $stream->id])
                ->log('admitted as '.$student->admission_number);

            return $student;
        });
    }

    /**
     * Why it can't be admitted yet, or null.
     */
    public static function notYet(AdmissionApplication $application): ?string
    {
        $current = AcademicYear::current()->value('name');

        return $current === $application->intake->entry_year ? null
            : "This is for {$application->intake->entry_year}. Admit the child when that school year starts here (it is {$current} now); until then the place stays accepted.";
    }

    private static function assertYear(AdmissionApplication $application): void
    {
        if (($reason = self::notYet($application)) !== null) {
            throw ValidationException::withMessages(['admit' => $reason]);
        }
    }
}
