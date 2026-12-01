<?php

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Admissions\AdmissionsSummary;
use App\Actions\Admissions\ChangeApplicationStatus;
use App\Actions\Admissions\CleanUpApplications;
use App\Actions\Admissions\RespondToApplication;
use App\Actions\Admissions\SaveIntake;
use App\Enums\ApplicationStatus as S;
use App\Enums\RoleKey;
use App\Livewire\Admissions\Applications;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
| Sprint 11 (online admissions) step 6: the summary, and removing old applicants' documents.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->intake = app(SaveIntake::class)->handle($this->admin, [
        'school_class_id' => SchoolClass::where('name', 'Primary 1')->sole()->id, 'entry_year' => '2027/2028',
        'opens_on' => '2026-10-01', 'closes_on' => '2027-03-31', 'places' => '5', 'fee' => '100', 'documents' => 'Birth certificate',
    ]);
});

it('counts each class\'s applications by stage, places left and fees paid', function () {
    $a = admissionApplication($this->intake, 'Ama');
    $b = admissionApplication($this->intake, 'Kofi');
    $c = admissionApplication($this->intake, 'Esi');
    // Paid at the office (only the fee actions set these, so they are not mass-assignable).
    foreach ([$a, $c] as $paid) {
        $paid->forceFill(['fee_paid_at' => now(), 'fee_method' => 'cash'])->save();
    }
    app(ChangeApplicationStatus::class)->handle($this->admin, $a, S::Offered);
    app(RespondToApplication::class)->accept(app(ChangeApplicationStatus::class)->handle($this->admin, $b, S::Offered));
    app(ChangeApplicationStatus::class)->handle($this->admin, $c, S::Declined);

    $summary = app(AdmissionsSummary::class)->handle();
    $row = $summary['rows'][0];

    expect($row['applied'])->toBe(3)->and($row['offered'])->toBe(1)->and($row['accepted'])->toBe(1)->and($row['closed'])->toBe(1)
        ->and($row['left'])->toBe(3)
        ->and($row['fees']->pesewas)->toBe(20000)
        ->and($summary['totals']['applied'])->toBe(3);

    Livewire::actingAs($this->admin)->test(Applications::class)->assertSee('Places left')->assertSee('GH₵200.00');
});

it('removes documents 12 months after an application is declined or withdrawn, and keeps the rest', function () {
    $declined = admissionApplication($this->intake, 'Ama');
    $waiting = admissionApplication($this->intake, 'Kofi');
    app(ChangeApplicationStatus::class)->handle($this->admin, $declined, S::Declined);
    app(ChangeApplicationStatus::class)->handle($this->admin, $waiting, S::Waitlisted);
    $path = $declined->documents()->sole()->path;

    $this->travel(11)->months();
    expect(app(CleanUpApplications::class)->handle())->toBe(0);

    $this->travel(2)->months();
    expect(app(CleanUpApplications::class)->handle())->toBe(1)
        ->and(Storage::disk('local')->exists($path))->toBeFalse()
        ->and($declined->documents()->sole()->path)->toBeNull()
        ->and($declined->fresh()->reference)->not->toBeEmpty() // the bare record stays
        ->and($waiting->documents()->sole()->path)->not->toBeNull();

    $this->actingAs($this->admin)->get(route('admissions.document', ['application' => $declined->id, 'document' => $declined->documents()->sole()->id]))->assertNotFound();
});

it('runs the clean-up every night from the scheduler', function () {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $e) => str_contains((string) $e->command, 'admissions:clean-up'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('30 2 * * *');
    $this->artisan('admissions:clean-up')->assertSuccessful();
});
