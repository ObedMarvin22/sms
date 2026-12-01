<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SetMeetingTimes;
use App\Enums\RoleKey;
use App\Livewire\Meetings\MyTimes;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\PtaMeetingTeacher;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 12 (PTA meetings) step 2: teachers' own times. Slots 14:00, 14:10 … 14:50.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->p4 = chatStream('Primary 4');
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: $this->p4);
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics']);
    $this->meeting = app(SaveMeeting::class)->handle($this->admin, [
        'title' => 'PTA meeting', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
        'booking_opens_at' => '2026-10-29T08:00', 'booking_closes_at' => '2026-11-12T18:00', 'teachers' => 'all',
    ]);
});

function times($by, $teacher, array $blocked = [], ?string $location = 'Primary 4A classroom'): PtaMeetingTeacher
{
    return app(SetMeetingTimes::class)->handle($by, test()->meeting, $teacher, $location, $blocked);
}

it('lets a teacher set where to find them and block times', function () {
    $row = times(userOf($this->mrsAsante), $this->mrsAsante, ['14:30', '14:00', '14:30']);

    expect($row->location)->toBe('Primary 4A classroom')->and($row->blocked)->toBe(['14:00', '14:30']);

    times(userOf($this->mrsAsante), $this->mrsAsante, [], '');
    expect(PtaMeetingTeacher::sole()->blocked)->toBe([])->and(PtaMeetingTeacher::sole()->location)->toBeNull();
});

it('lets staff who manage settings set any teacher\'s times, and no one else', function () {
    expect(times($this->admin, $this->mrAddo, ['14:50'])->blocked)->toBe(['14:50'])
        ->and(fn () => times(userOf($this->mrAddo), $this->mrsAsante))->toThrow(AuthorizationException::class);
});

it('refuses a teacher not at the meeting, a time that is not a slot, and a booked slot', function () {
    $stranger = chatTeacher('Kofi Owusu', classOf: chatStream('Primary 6'));
    $p4Only = app(SaveMeeting::class)->handle($this->admin, [
        'title' => 'Primary 4 only', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
        'booking_opens_at' => '2026-10-29T08:00', 'booking_closes_at' => '2026-11-12T18:00', 'teachers' => 'all',
        'school_class_ids' => [$this->p4->school_class_id],
    ]);
    expect(fn () => app(SetMeetingTimes::class)->handle($this->admin, $p4Only, $stranger, null, []))->toThrow(ValidationException::class, 'does not meet parents')
        ->and(fn () => times($this->admin, $this->mrsAsante, ['14:05']))->toThrow(ValidationException::class, 'not slots');

    PtaBooking::create(['pta_meeting_id' => $this->meeting->id, 'staff_id' => $this->mrsAsante->id, 'starts_at' => '14:20:00', 'student_id' => chatChild('Ama', $this->p4)->id]);
    expect(fn () => times($this->admin, $this->mrsAsante, ['14:20']))->toThrow(ValidationException::class, 'A parent has booked 14:20');
});

it('lets a teacher block times on screen, showing booked ones', function () {
    PtaBooking::create(['pta_meeting_id' => $this->meeting->id, 'staff_id' => $this->mrsAsante->id, 'starts_at' => '14:20:00', 'student_id' => chatChild('Ama', $this->p4)->id]);

    Livewire::actingAs(userOf($this->mrsAsante))->test(MyTimes::class)
        ->assertSee('PTA meeting, 13 Nov')->assertSee('booked')
        ->call('toggle', '14:40')->set('location', 'Primary 4A')->call('save')->assertHasNoErrors();

    expect(PtaMeetingTeacher::where('staff_id', $this->mrsAsante->id)->sole()->blocked)->toBe(['14:40']);
});

it('says so when a teacher has no meeting coming', function () {
    PtaMeeting::query()->update(['meets_on' => '2026-10-01']);

    Livewire::actingAs(userOf($this->mrAddo))->test(MyTimes::class)->assertSee('no PTA meeting coming up');
});
