<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Admissions\ApplicationCode;
use App\Actions\Admissions\SaveIntake;
use App\Actions\Admissions\SubmitApplication;
use App\Enums\ApplicationStatus;
use App\Enums\RoleKey;
use App\Livewire\Admissions\Apply;
use App\Models\AdmissionApplication;
use App\Models\AdmissionIntake;
use App\Models\MessageCreditEntry;
use App\Models\Programme;
use App\Models\SchoolClass;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\ApplicationReceived;
use App\Services\Sms\SmsGateway;
use App\Support\Phone;
use App\Support\Students\AdmissionNumberFormat;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fakes\FakeSmsGateway;

/*
| Sprint 11 (online admissions) step 2: the public Apply page. No account; the phone is
| confirmed by SMS code; the parent gets a reference and a private tracking link.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool(); // Wednesday 28 Oct 2026
    $this->onSchool($this->school);
    $this->sms = new FakeSmsGateway;
    app()->instance(SmsGateway::class, $this->sms);
    MessageCreditEntry::factory()->for($this->school)->create(['units' => 200]);

    $admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $admin->assignRole(RoleKey::Administrator->value);
    $this->intake = app(SaveIntake::class)->handle($admin, [
        'school_class_id' => SchoolClass::where('name', 'Primary 1')->sole()->id, 'entry_year' => '2027/2028',
        'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'fee' => '100', 'documents' => "Birth certificate\nPassport photo",
    ]);
    $this->shsIntake = app(SaveIntake::class)->handle($admin, [
        'school_class_id' => SchoolClass::where('name', 'SHS 1')->sole()->id, 'entry_year' => '2027/2028',
        'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'documents' => 'Last report card',
    ]);
});

function confirmPhone(string $phone = '0244123456'): void
{
    app(ApplicationCode::class)->send($phone, '10.0.0.1');
    app(ApplicationCode::class)->confirm($phone, (string) test()->sms->lastCodeTo((string) Phone::normalise($phone)));
}

function applicationInput(array $data = []): array
{
    return [
        'admission_intake_id' => test()->intake->id, 'first_name' => 'Abena', 'last_name' => 'Mensah', 'date_of_birth' => '2021-03-14',
        'gender' => 'female', 'previous_school' => 'Little Stars Nursery', 'guardian_name' => 'Akosua Mensah', 'relationship' => 'mother',
        'phone' => '0244123456', 'email' => 'akosua@example.com', ...$data,
    ];
}

function documents(int $count = 2): array
{
    return array_map(fn ($i) => UploadedFile::fake()->image("doc{$i}.jpg"), range(0, $count - 1));
}

describe('the phone code', function () {
    it('texts a six-digit code and confirms it', function () {
        expect(app(ApplicationCode::class)->send('024 412 3456', '10.0.0.1'))->toBe('+233244123456')
            ->and(SmsMessage::where('to', '+233244123456')->sole()->event)->toBe('otp')
            ->and($this->sms->lastCodeTo('+233244123456'))->toMatch('/^\d{6}$/');

        app(ApplicationCode::class)->confirm('0244123456', (string) $this->sms->lastCodeTo('+233244123456'));
        expect(ApplicationCode::isVerified($this->school->id, '+233244123456'))->toBeTrue();
    });

    it('refuses a wrong code, and gives up after five tries', function () {
        app(ApplicationCode::class)->send('0244123456', '10.0.0.1');
        foreach (range(1, 5) as $try) {
            expect(fn () => app(ApplicationCode::class)->confirm('0244123456', '000000'))->toThrow(ValidationException::class, 'not right');
        }

        $code = (string) $this->sms->lastCodeTo('+233244123456');
        expect(fn () => app(ApplicationCode::class)->confirm('0244123456', $code))->toThrow(ValidationException::class, 'expired')
            ->and(ApplicationCode::isVerified($this->school->id, '+233244123456'))->toBeFalse();
    });

    it('waits a minute between codes, and limits a number to five an hour', function () {
        app(ApplicationCode::class)->send('0244123456', '10.0.0.1');
        expect(fn () => app(ApplicationCode::class)->send('0244123456', '10.0.0.1'))->toThrow(ValidationException::class, 'Please wait');

        foreach (range(2, 5) as $n) {
            $this->travel(61)->seconds();
            app(ApplicationCode::class)->send('0244123456', '10.0.0.1');
        }
        $this->travel(61)->seconds();
        expect(fn () => app(ApplicationCode::class)->send('0244123456', '10.0.0.1'))->toThrow(ValidationException::class, 'Too many codes for this number');
    });

    it('refuses a number that is not Ghanaian', function () {
        app(ApplicationCode::class)->send('12345', '10.0.0.1');
    })->throws(ValidationException::class, 'Ghana phone number');
});

describe('sending the application', function () {
    it('cannot be sent without the phone\'s SMS code', function () {
        expect(fn () => app(SubmitApplication::class)->handle(applicationInput(), documents(), '10.0.0.1'))
            ->toThrow(ValidationException::class, 'Confirm your phone number')
            ->and(AdmissionApplication::count())->toBe(0);
    });

    it('records the application, its documents, a reference and a private key', function () {
        confirmPhone();

        $result = app(SubmitApplication::class)->handle(applicationInput(), documents(), '10.0.0.1');
        $application = $result['application']->fresh(['documents']);
        $prefix = AdmissionNumberFormat::for($this->school)->prefix;

        expect($application->reference)->toBe("{$prefix}-APP-2027-0001")
            ->and($application->status)->toBe(ApplicationStatus::Submitted)
            ->and($application->phone)->toBe('+233244123456')
            ->and($application->fee->pesewas)->toBe(10000)
            ->and($application->documents->pluck('label')->all())->toBe(['Birth certificate', 'Passport photo'])
            ->and(Storage::disk('local')->exists($application->documents[0]->path))->toBeTrue()
            ->and($application->hasTrackingKey($result['key']))->toBeTrue()
            ->and($application->hasTrackingKey('wrong'))->toBeFalse()
            ->and($application->tracking_hash)->not->toBe($result['key']); // stored hashed

        // The next one counts on.
        confirmPhone('0244123457');
        $second = app(SubmitApplication::class)->handle(applicationInput(['phone' => '0244123457']), documents(), '10.0.0.2');
        expect($second['application']->reference)->toBe("{$prefix}-APP-2027-0002");
    });

    it('needs every document, an open class, the programme for SHS, and an empty trap field', function (array $data, ?int $files, string $error) {
        confirmPhone();
        if ($error === 'closed') {
            $this->intake->forceFill(['closed_at' => now()])->save();
        }

        if (($data['admission_intake_id'] ?? null) === 'shs') {
            $data['admission_intake_id'] = $this->shsIntake->id;
        }

        expect(fn () => app(SubmitApplication::class)->handle(applicationInput($data), documents($files ?? 2), '10.0.0.1'))
            ->toThrow(ValidationException::class, $error === 'closed' ? 'closed' : $error);
    })->with([
        'a document missing' => [[], 1, 'Attach the Passport photo'],
        'closed' => [[], null, 'closed'],
        'SHS without a programme' => [['admission_intake_id' => 'shs'], 1, 'Choose the programme'],
        'trap filled' => [['website' => 'http://spam.example'], null, 'Something went wrong'],
        'too young' => [['date_of_birth' => '2026-06-01'], null, 'Check the date of birth'],
        'bad email' => [['email' => 'not-an-email'], null, 'real email address'],
    ]);

    it('takes the SHS programme the child wants', function () {
        confirmPhone();
        $science = Programme::where('name', 'General Science')->sole();

        $result = app(SubmitApplication::class)->handle(applicationInput(['admission_intake_id' => $this->shsIntake->id, 'programme_id' => $science->id]), documents(1), '10.0.0.1');

        expect($result['application']->programme_id)->toBe($science->id)->and($result['application']->fee->isZero())->toBeTrue();
    });

    it('limits one device to five applications an hour', function () {
        foreach (range(1, 5) as $n) {
            confirmPhone("024412345{$n}");
            app(SubmitApplication::class)->handle(applicationInput(['phone' => "024412345{$n}"]), documents(), '10.0.0.9');
            $this->travel(61)->seconds();
        }
        confirmPhone('0244123459');

        expect(fn () => app(SubmitApplication::class)->handle(applicationInput(['phone' => '0244123459']), documents(), '10.0.0.9'))
            ->toThrow(ValidationException::class, 'Too many applications from this device');
    });
});

it('takes an application on the Apply page and emails the tracking link', function () {
    Notification::fake();
    app(CurrentSchool::class)->set($this->school);

    $page = Livewire::test(Apply::class)
        ->assertSee('Apply for a place')->assertSee('Primary 1, 2027/2028')
        ->set('form.admission_intake_id', (string) $this->intake->id)
        ->assertSee('Birth certificate')
        ->set('form.first_name', 'Abena')->set('form.last_name', 'Mensah')->set('form.date_of_birth', '2021-03-14')->set('form.gender', 'female')
        ->set('form.guardian_name', 'Akosua Mensah')->set('form.relationship', 'mother')->set('form.email', 'akosua@example.com')
        ->set('form.phone', '0244123456')
        ->call('submit')->assertHasErrors('code'); // not confirmed yet

    $page->call('sendCode')->assertSet('codeSent', true)
        ->set('code', (string) $this->sms->lastCodeTo('+233244123456'))->call('confirmCode')->assertSee('is confirmed')
        ->set('files.0', UploadedFile::fake()->image('birth.jpg'))->set('files.1', UploadedFile::fake()->image('photo.jpg'))
        ->call('submit')->assertHasNoErrors()
        ->assertSee('Application received')->assertSee('APP-2027-0001')->assertSee('The application fee is GH₵100.00');

    Notification::assertSentOnDemand(ApplicationReceived::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'akosua@example.com'
        && str_contains($n->url, '/apply/'.$n->reference.'?key='));
});

it('says applications are closed when no class is open', function () {
    AdmissionIntake::query()->update(['closed_at' => now()]);

    $this->get('http://greenhill.localhost/apply')->assertOk()->assertSee('Applications are closed');
});

it('shows the tracking page only with the right key', function () {
    confirmPhone();
    $result = app(SubmitApplication::class)->handle(applicationInput(), documents(), '10.0.0.1');
    $reference = $result['application']->reference;

    $this->get("http://greenhill.localhost/apply/{$reference}?key={$result['key']}")->assertOk()
        ->assertSee('Abena Mensah')->assertSee('Received')->assertSee('Birth certificate, Passport photo');
    $this->get("http://greenhill.localhost/apply/{$reference}?key=wrong")->assertNotFound();
    $this->get("http://greenhill.localhost/apply/{$reference}")->assertNotFound();
});
