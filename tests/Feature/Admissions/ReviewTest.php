<?php

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';
require_once __DIR__.'/../Fees/helpers.php';

use App\Actions\Admissions\ChangeApplicationStatus;
use App\Actions\Admissions\SaveIntake;
use App\Actions\Sms\SetSmsSettings;
use App\Enums\ApplicationStatus as S;
use App\Enums\RoleKey;
use App\Livewire\Admissions\Applications;
use App\Livewire\Admissions\ApplicationShow;
use App\Models\Activity;
use App\Models\AdmissionApplication;
use App\Models\MessageCreditEntry;
use App\Models\SchoolClass;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\ApplicationUpdated;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 11 (online admissions) step 4: reviewing applications. Today is Wed 28 Oct 2026, 09:00.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    MessageCreditEntry::factory()->for($this->school)->create(['units' => 200]);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create(['name' => 'Mrs Owusu']);
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->intake = app(SaveIntake::class)->handle($this->admin, [
        'school_class_id' => SchoolClass::where('name', 'Primary 1')->sole()->id, 'entry_year' => '2027/2028',
        'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'places' => '2', 'fee' => '100', 'documents' => 'Birth certificate',
    ]);
    $this->abena = admissionApplication($this->intake, 'Abena');
});

function move(S $to, array $data = [], $application = null): AdmissionApplication
{
    return app(ChangeApplicationStatus::class)->handle(test()->admin, $application ?? test()->abena, $to, $data);
}

describe('decisions', function () {
    it('invites for a set time, then offers a place, logged and emailed', function () {
        Notification::fake();

        move(S::Invited, ['interview_at' => '2026-10-31T09:00', 'note' => 'Bring the last report card.']);
        $offered = move(S::Offered);

        expect($offered->status)->toBe(S::Offered)
            ->and($offered->interview_at->format('Y-m-d H:i'))->toBe('2026-10-31 09:00')
            ->and($offered->status_changed_by)->toBe($this->admin->id)
            ->and(ChangeApplicationStatus::message($offered))->toBe('Good news: Abena is offered a place in Primary 1. Please accept or decline on the application page.')
            ->and(Activity::where('event', 'status_changed')->count())->toBe(2);
        Notification::assertSentOnDemandTimes(ApplicationUpdated::class, 2);
        Notification::assertSentOnDemand(ApplicationUpdated::class, fn ($n) => str_contains($n->message, 'Saturday 31 October 2026 at 09:00') && str_contains($n->message, 'Bring the last report card.'));
    });

    it('needs an interview time from now on', function (string $when) {
        move(S::Invited, ['interview_at' => $when]);
    })->with(['', '2026-10-27T09:00', 'next saturday'])->throws(ValidationException::class, 'date and time');

    it('refuses moves that make no sense', function () {
        move(S::Declined);

        move(S::Offered);
    })->throws(ValidationException::class, "can't be moved");

    it('offers no more places than the class has', function () {
        move(S::Offered);
        move(S::Offered, application: admissionApplication($this->intake, 'Kofi'));

        $esi = admissionApplication($this->intake, 'Esi');
        expect(fn () => move(S::Offered, application: $esi))->toThrow(ValidationException::class, 'All 2 places in Primary 1 are offered')
            ->and(move(S::Waitlisted, application: $esi)->status)->toBe(S::Waitlisted);
    });

    it('texts invitations and offers only when the school turned that SMS on', function () {
        move(S::Invited, ['interview_at' => '2026-10-31T09:00']);
        expect(SmsMessage::where('event', 'admission_update')->count())->toBe(0);

        app(SetSmsSettings::class)->handle($this->school, ['admission_update'], '50');
        move(S::Offered);
        move(S::Waitlisted, application: admissionApplication($this->intake, 'Kofi')); // waiting list: no SMS

        expect(SmsMessage::where('event', 'admission_update')->pluck('to')->all())->toBe([$this->abena->phone]);
    });

    it('is for staff who manage admissions', function () {
        app(ChangeApplicationStatus::class)->handle(staffWith(RoleKey::Bursar), $this->abena, S::Offered);
    })->throws(AuthorizationException::class);
});

describe('the screens', function () {
    it('lists, counts, filters and searches applications', function () {
        $kofi = admissionApplication($this->intake, 'Kofi');
        move(S::Offered, application: $kofi);

        Livewire::actingAs($this->admin)->test(Applications::class)
            ->assertSee('Abena Mensah')->assertSee('Kofi Mensah')->assertSee('Offered a place')
            ->set('status', 'offered')->assertDontSee('Abena Mensah')->assertSee('Kofi Mensah')
            ->set('status', '')->set('search', 'abena')->assertSee('Abena Mensah')->assertDontSee('Kofi Mensah')
            ->set('search', $this->abena->reference)->assertSee('Abena Mensah')
            ->set('search', '0'.substr($kofi->phone, 4))->assertSee('Kofi Mensah')->assertDontSee('Abena Mensah')
            ->set('search', 'nobody')->assertSee('No application matches');
    });

    it('decides from the application page, and lets a bursar mark the fee paid but not decide', function () {
        Livewire::actingAs($this->admin)->test(ApplicationShow::class, ['application' => $this->abena])
            ->assertSee('Birth certificate')->assertSee('Offer a place')
            ->call('startMove', 'offered')->call('confirmMove')->assertHasNoErrors();
        expect($this->abena->fresh()->status)->toBe(S::Offered);

        $bursar = staffWith(RoleKey::Bursar);
        Livewire::actingAs($bursar)->test(ApplicationShow::class, ['application' => $this->abena])
            ->assertDontSee('Waiting list')->assertSee('Paid at the office')
            ->set('feeMethod', 'cash')->call('recordFee')->assertHasNoErrors()->assertSee('paid');
        expect($this->abena->fresh()->fee_method)->toBe('cash');
    });

    it('opens a document for staff, and refuses others', function () {
        $document = $this->abena->documents()->sole();
        $url = route('admissions.document', ['application' => $this->abena->id, 'document' => $document->id]);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->for($this->school)->create())->get($url)->assertForbidden();
        $this->actingAs($this->admin)->get(route('admissions.applications'))->assertOk();
    });

    it('shows the parent the decision on their page', function () {
        move(S::Waitlisted, ['note' => 'We expect places in January.']);

        $this->get("http://greenhill.localhost/apply/{$this->abena->reference}?key=key-{$this->abena->reference}")->assertOk()
            ->assertSee('On the waiting list')->assertSee('We expect places in January.');
    });
});
