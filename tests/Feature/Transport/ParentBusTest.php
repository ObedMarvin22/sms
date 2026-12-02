<?php

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Transport\ReportBusAbsence;
use App\Actions\Transport\RunTrip;
use App\Actions\Transport\SaveTransport;
use App\Actions\Transport\SetRider;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Enums\TripStatus;
use App\Models\BusAbsence;
use App\Models\Guardian;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\BusUpdate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 16 (transport) step 4: the parent Bus section, "not taking the bus", and notices.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $save = app(SaveTransport::class);
    $bus = $save->bus($this->admin, ['name' => 'Bus 1', 'registration' => 'GR 2471-21', 'seats' => '30']);
    $this->route = $save->route($this->admin, ['name' => 'Adenta', 'bus_id' => (string) $bus->id, 'stops' => [
        ['name' => 'Adenta Barrier', 'morning_at' => '06:30', 'afternoon_at' => '15:50'],
    ]]);
    $p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $p4);
    $this->esi = chatChild('Esi', $p4);
    $this->mother = chatParent($this->ama);
    $this->other = chatParent($this->esi, '+233244000222', name: 'Efua Mensah');
    foreach ([$this->ama, $this->esi] as $child) {
        app(SetRider::class)->handle($this->admin, $child, ['bus_route_id' => $this->route->id, 'route_stop_id' => $this->route->stops[0]->id, 'trips' => 'both']);
    }
    $this->run = app(RunTrip::class);
});

function asParent(Guardian $guardian): void
{
    test()->withToken(app(IssueParentToken::class)->handle(User::findOrFail($guardian->user_id), 'test'));
}

it('shows a parent only their own children on the bus, with today\'s trips', function () {
    $trip = $this->run->start($this->admin, $this->route, 'morning');
    $this->run->mark($this->admin, $trip, $this->ama, TripStatus::OnBoard);
    asParent($this->mother);

    $this->getJson('http://greenhill.localhost/api/v1/bus')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.child.name', 'Ama')
        ->assertJsonPath('data.0.stop.name', 'Adenta Barrier')
        ->assertJsonPath('data.0.stop.morning_at', '06:30')
        ->assertJsonPath('data.0.today.morning.label', 'On the bus')
        ->assertJsonPath('data.0.today.afternoon', null)
        ->assertJsonMissing(['name' => 'Esi']);

    $this->postJson('http://greenhill.localhost/api/v1/bus-absences', ['student_id' => $this->esi->id, 'date' => '2026-10-29', 'trips' => 'both'])->assertNotFound();
    $this->getJson('http://greenhill.localhost/api/v1/children')->assertJsonPath('data.0.bus', true);
});

it('lets a parent say a child is not taking the bus, which the attendant sees, and undo it', function () {
    asParent($this->mother);
    $id = $this->postJson('http://greenhill.localhost/api/v1/bus-absences', ['student_id' => $this->ama->id, 'date' => '2026-10-28', 'trips' => 'afternoon', 'note' => 'Grandma is collecting'])
        ->assertCreated()->json('data.id');

    $this->travelTo('2026-10-28 15:00');
    $sheet = RunTrip::sheet($this->run->start($this->admin, $this->route, 'afternoon'));
    expect($sheet->firstWhere('rider.student_id', $this->ama->id)['away']?->note)->toBe('Grandma is collecting')
        ->and($sheet->firstWhere('rider.student_id', $this->esi->id)['away'])->toBeNull()
        ->and(Activity::where(['log_name' => 'transport', 'subject_type' => BusAbsence::class])->count())->toBe(1);

    $this->getJson('http://greenhill.localhost/api/v1/bus')->assertJsonPath('data.0.away.0.trips_label', 'Afternoon only');
    $this->deleteJson("http://greenhill.localhost/api/v1/bus-absences/{$id}")->assertOk();
    expect(BusAbsence::count())->toBe(0);
});

it('refuses a trip that has left, a past or far day, and a parent without full access', function () {
    $report = app(ReportBusAbsence::class);
    $this->run->start($this->admin, $this->route, 'morning');

    expect(fn () => $report->handle($this->mother, $this->ama, '2026-10-28', 'both'))->toThrow(ValidationException::class, 'morning bus has already left')
        ->and($report->handle($this->mother, $this->ama, '2026-10-28', 'afternoon')->exists)->toBeTrue()
        ->and(fn () => $report->handle($this->mother, $this->ama, '2026-10-27', 'both'))->toThrow(ValidationException::class, 'next four weeks')
        ->and(fn () => $report->handle($this->mother, $this->ama, '2026-12-28', 'both'))->toThrow(ValidationException::class, 'next four weeks');

    $aunt = chatParent($this->ama, '+233244000333', GuardianAccess::Limited, 'Abla Owusu');
    expect(fn () => $report->handle($aunt, $this->ama, '2026-10-29', 'both'))->toThrow(AuthorizationException::class);
});

it('tells parents when their child gets on and off the bus, or is brought back to school', function () {
    Notification::fake();
    $this->travelTo('2026-10-28 15:10');
    $trip = $this->run->start($this->admin, $this->route, 'afternoon');
    $this->run->mark($this->admin, $trip, $this->ama, TripStatus::OnBoard);
    $this->run->mark($this->admin, $trip, $this->esi, TripStatus::NotHere);
    $this->run->mark($this->admin, $trip, $this->esi, TripStatus::OnBoard);
    $this->travelTo('2026-10-28 15:52');
    $this->run->mark($this->admin, $trip, $this->ama, TripStatus::DroppedOff);
    $this->run->mark($this->admin, $trip, $this->esi, TripStatus::BackToSchool);

    Notification::assertSentToTimes($this->mother, BusUpdate::class, 2);
    Notification::assertSentTo($this->mother, BusUpdate::class, fn ($n) => $n->message() === 'Ama was dropped off at Adenta Barrier at 15:52.');
    Notification::assertSentToTimes($this->other, BusUpdate::class, 2); // on, back to school: not "not here"
    Notification::assertSentTo($this->other, BusUpdate::class, fn ($n) => str_contains($n->message(), 'Esi was brought back to school at 15:52. Esi is safe.'));
});

it('sends the bus notices by SMS only when the school turns them on', function () {
    $trip = $this->run->start($this->admin, $this->route, 'morning');
    $this->run->mark($this->admin, $trip, $this->ama, TripStatus::OnBoard);
    $before = SmsMessage::count();
    expect($before)->toBe(SmsMessage::where('event', '!=', 'bus')->count());

    $this->school->forceFill(['settings' => [...($this->school->settings ?? []), 'sms_events' => ['bus']]])->save();
    $this->run->mark($this->admin, $trip, $this->esi, TripStatus::OnBoard);
    expect(SmsMessage::where('event', 'bus')->count())->toBe(1);
});
