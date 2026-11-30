<?php

namespace Database\Seeders;

use App\Actions\Announcements\PermissionSlips;
use App\Actions\Announcements\PublishDocument;
use App\Actions\Homework\SetHomework;
use App\Actions\Pickup\RegisterPickupPerson;
use App\Actions\Pickup\SetPickupRestriction;
use App\Enums\PickupPersonStatus;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\PermissionSlip;
use App\Models\PickupPerson;
use App\Models\PickupRestriction;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolDocument;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Sprint 8 demo data at Greenhill (run by DatabaseSeeder after DemoChatSeeder), through the
 * real Actions where it matters:
 *
 * - homework for Primary 4A (the demo teacher's class): Mathematics and Science;
 * - an authorised pickup person for the demo parent's child in 4A, an aunt with a photo, whose
 *   PIN is PIN (a demo value, like the demo password; the school is local only);
 * - a "not allowed to collect" restriction on another 4A child, so handover shows it;
 * - a permission slip with a cost from the demo teacher to 4A, and the school rules document.
 *
 * Running it again changes nothing.
 */
class DemoPickupSeeder extends Seeder
{
    /** The demo pickup person's PIN, for trying the handover screen locally. */
    public const PIN = '246810';

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoPickupSeeder must never run in production.');
        }
        $school = School::where('subdomain', 'greenhill')->first();
        if ($school !== null) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $teacher = User::where('email', 'teacher@greenhill.test')->first();
        $head = User::where('email', 'head@greenhill.test')->first();
        $admin = User::where('email', 'admin@greenhill.test')->first();
        $p4a = SchoolClass::where('name', 'Primary 4')->first()?->streams()->orderBy('name')->first();
        $term = Term::current()->first();
        if ($teacher === null || $head === null || $admin === null || $p4a === null || $term === null) {
            return;
        }

        // Homework, once.
        if (! Homework::where('stream_id', $p4a->id)->exists()) {
            $set = app(SetHomework::class);
            foreach ([
                ['Mathematics', 'Fractions, page 24', 'Questions 1 to 10. Show your working.', 2],
                ['Science', 'Plants we eat', 'Draw three plants we eat and label the part we eat.', 4],
            ] as [$subjectName, $title, $details, $dueIn]) {
                $subject = Subject::where('name', $subjectName)->first();
                if ($subject !== null) {
                    $set->handle($teacher, $term, $p4a, $subject, ['title' => $title, 'details' => $details, 'due_on' => today()->addDays($dueIn)->toDateString()]);
                }
            }
        }

        // The demo parent's 4A child: an aunt who may collect, with a known demo PIN.
        $parentLink = GuardianStudent::with(['guardian', 'student'])
            ->whereIn('student_id', Enrolment::current()->where('stream_id', $p4a->id)->select('student_id'))
            ->whereIn('guardian_id', Guardian::whereNotNull('user_id')->select('id'))->first();
        if ($parentLink !== null && ! PickupPerson::where('guardian_id', $parentLink->guardian_id)->exists()) {
            $person = app(RegisterPickupPerson::class)->handle($parentLink->guardian, [
                'name' => 'Abena Mensah', 'phone' => '0244555666', 'relationship' => 'Aunt', 'kind' => 'relative',
                'student_ids' => [$parentLink->student_id],
            ], $this->photo());
            // Skips the parent's SMS code step for the demo; the PIN is the documented demo value.
            $person->forceFill([
                'status' => PickupPersonStatus::Active, 'confirmed_at' => now(), 'confirm_code_hash' => null,
                'confirm_expires_at' => null, 'pin_hash' => Hash::make(self::PIN),
            ])->save();
        }

        // A restriction on another 4A child, so the handover screen shows one.
        if (! PickupRestriction::exists()) {
            $other = Student::whereIn('id', Enrolment::current()->where('stream_id', $p4a->id)->select('student_id'))
                ->when($parentLink !== null, fn ($q) => $q->whereKeyNot($parentLink?->student_id))
                ->orderBy('first_name')->first();
            if ($other !== null) {
                app(SetPickupRestriction::class)->handle($head, $other, [
                    'name' => 'Kwabena Asante', 'description' => 'Father', 'reason' => 'Court order of 3 Nov 2026, copy in the file',
                ]);
            }
        }

        // A permission slip with a cost, and the school rules.
        if (! PermissionSlip::exists()) {
            app(PermissionSlips::class)->send($teacher, [
                'title' => 'Primary 4A trip to the Accra Zoo', 'details' => "Next Friday, 9:00 to 14:00. Bring a packed lunch and water.\nThe cost covers the bus and entry.",
                'stream_ids' => [$p4a->id], 'answer_by' => today()->addDays(7)->toDateString(), 'cost' => '30.00',
            ]);
        }
        if (! SchoolDocument::exists()) {
            app(PublishDocument::class)->handle($admin, ['title' => 'School rules 2026/27', 'description' => 'Uniform, punctuality and behaviour.'], $this->pdf());
        }
    }

    private function photo(): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pic');
        $image = imagecreatetruecolor(240, 240);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 198, 156, 109));
        imagefilledellipse($image, 120, 105, 120, 140, (int) imagecolorallocate($image, 59, 42, 26));
        imagejpeg($image, $path);

        return new UploadedFile($path, 'abena.jpg', 'image/jpeg', null, true);
    }

    private function pdf(): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF");

        return new UploadedFile($path, 'school-rules.pdf', 'application/pdf', null, true);
    }
}
