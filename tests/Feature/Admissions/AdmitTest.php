<?php

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Admissions\AdmitApplicant;
use App\Actions\Admissions\ChangeApplicationStatus;
use App\Actions\Admissions\RespondToApplication;
use App\Actions\Admissions\SaveIntake;
use App\Actions\ParentAuth\FindParentGuardian;
use App\Enums\ApplicationStatus as S;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Livewire\Admissions\ApplicationShow;
use App\Livewire\Admissions\Track;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\AdmissionApplication;
use App\Models\AdmissionIntake;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Programme;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 11 (online admissions) step 5: the parent accepts, and staff admit. The school year is
| 2026/2027, so a 2026/2027 place can be admitted now and a 2027/2028 one waits.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->p2 = SchoolClass::where('name', 'Primary 2')->sole();
    $this->year = AcademicYear::current()->sole()->name;
    $this->now = openFor($this->p2, $this->year);
    $this->abena = admissionApplication($this->now, 'Abena');
});

function openFor(SchoolClass $class, string $year): AdmissionIntake
{
    return app(SaveIntake::class)->handle(test()->admin, [
        'school_class_id' => $class->id, 'entry_year' => $year, 'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'documents' => 'Birth certificate',
    ]);
}

function offerAndAccept(AdmissionApplication $application): AdmissionApplication
{
    app(ChangeApplicationStatus::class)->handle(test()->admin, $application, S::Offered);

    return app(RespondToApplication::class)->accept($application);
}

describe('the parent answers', function () {
    it('accepts or declines an offer on the tracking page', function () {
        app(ChangeApplicationStatus::class)->handle($this->admin, $this->abena, S::Offered);

        Livewire::withQueryParams(['key' => "key-{$this->abena->reference}"])->test(Track::class, ['reference' => $this->abena->reference])
            ->assertSee('Accept the place')->call('accept')->assertSee('You accepted the place');
        expect($this->abena->fresh()->status)->toBe(S::Accepted);

        $kofi = admissionApplication($this->now, 'Kofi');
        app(ChangeApplicationStatus::class)->handle($this->admin, $kofi, S::Offered);
        Livewire::withQueryParams(['key' => "key-{$kofi->reference}"])->test(Track::class, ['reference' => $kofi->reference])->call('decline');
        expect($kofi->fresh()->status)->toBe(S::Withdrawn)
            ->and(Activity::where('event', 'parent_responded')->pluck('description')->all())->toBe(['offer accepted', 'offer declined by the parent']);
    });

    it('can withdraw before admission, and only answer an offer', function () {
        expect(fn () => app(RespondToApplication::class)->accept($this->abena))->toThrow(ValidationException::class, 'Only an offered place');

        app(RespondToApplication::class)->withdraw($this->abena);
        expect($this->abena->fresh()->status)->toBe(S::Withdrawn)
            ->and(fn () => app(RespondToApplication::class)->withdraw($this->abena->fresh()))->toThrow(ValidationException::class, 'no longer be withdrawn');
    });
});

describe('admitting', function () {
    it('makes the student, enrols them and adds the parent as a guardian, once', function () {
        offerAndAccept($this->abena);
        $stream = $this->p2->streams()->sole();

        $student = app(AdmitApplicant::class)->handle($this->admin, $this->abena, $stream);

        $application = $this->abena->fresh();
        $link = GuardianStudent::with('guardian')->where('student_id', $student->id)->sole();
        expect($student->full_name)->toBe('Abena Mensah')
            ->and($student->admission_number)->not->toBeEmpty()
            ->and($student->date_of_birth->toDateString())->toBe('2021-03-14')
            ->and($student->currentEnrolment->stream_id)->toBe($stream->id)
            ->and($application->status)->toBe(S::Admitted)->and($application->student_id)->toBe($student->id)
            ->and($link->guardian->phone)->toBe($application->phone)
            ->and($link->guardian->name)->toBe("Abena's mother")
            ->and($link->access_level)->toBe(GuardianAccess::Full)
            // The parent can now sign up to the parent app with "Get started".
            ->and(app(FindParentGuardian::class)->handle($application->phone)?->is($link->guardian))->toBeTrue();

        expect(fn () => app(AdmitApplicant::class)->handle($this->admin, $application, $stream))->toThrow(ValidationException::class, 'already admitted')
            ->and(Student::count())->toBe(1);
    });

    it('links a parent already on file instead of adding them twice', function () {
        $sister = chatChild('Esi', chatStream('Primary 5'));
        $mother = chatParent($sister, '+233244009999', name: 'Akosua Mensah');
        $abena = admissionApplication($this->now, 'Ama', ['phone' => '+233244009999']);
        offerAndAccept($abena);

        $student = app(AdmitApplicant::class)->handle($this->admin, $abena, $this->p2->streams()->sole());

        expect(Guardian::where('phone', '+233244009999')->count())->toBe(1)
            ->and($mother->fresh()->links()->pluck('student_id')->sort()->values()->all())->toBe(collect([$sister->id, $student->id])->sort()->values()->all());
    });

    it('keeps the SHS programme', function () {
        $science = Programme::where('name', 'General Science')->sole();
        $shs = openFor(SchoolClass::where('name', 'SHS 1')->sole(), $this->year);
        $kwame = admissionApplication($shs, 'Kwame', ['programme_id' => $science->id]);
        offerAndAccept($kwame);

        $student = app(AdmitApplicant::class)->handle($this->admin, $kwame, chatStream('SHS 1'));

        expect($student->currentEnrolment->programme_id)->toBe($science->id);
    });

    it('waits for next year\'s intake, and refuses an unaccepted place or the wrong class', function () {
        $later = admissionApplication(openFor($this->p2, '2027/2028'), 'Yaw');
        offerAndAccept($later);
        expect(fn () => app(AdmitApplicant::class)->handle($this->admin, $later, $this->p2->streams()->sole()))
            ->toThrow(ValidationException::class, 'This is for 2027/2028');

        expect(fn () => app(AdmitApplicant::class)->handle($this->admin, $this->abena, $this->p2->streams()->sole()))
            ->toThrow(ValidationException::class, 'once the parent has accepted');

        offerAndAccept($this->abena);
        expect(fn () => app(AdmitApplicant::class)->handle($this->admin, $this->abena, chatStream('Primary 5')))
            ->toThrow(ValidationException::class, 'Choose a stream of Primary 2');
    });
});

it('admits from the application page', function () {
    offerAndAccept($this->abena);

    Livewire::actingAs($this->admin)->test(ApplicationShow::class, ['application' => $this->abena])
        ->assertSee('The parent accepted the place')
        ->call('admit')->assertHasNoErrors()
        ->assertSee('Open the student\'s record');
    expect($this->abena->fresh()->status)->toBe(S::Admitted);
});
