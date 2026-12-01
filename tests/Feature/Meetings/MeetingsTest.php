<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Meetings\MeetingRules;
use App\Actions\Meetings\SaveMeeting;
use App\Enums\RoleKey;
use App\Livewire\Meetings\Index;
use App\Models\CalendarEvent;
use App\Models\PtaMeeting;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Meetings\MeetingSlots;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 12 (PTA meetings) step 1: meeting days. Today is Wednesday 28 Oct 2026.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: $this->p4);
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics', 'Science']);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: $this->p5);
});

function meeting(array $data = [], ?PtaMeeting $meeting = null): PtaMeeting
{
    return app(SaveMeeting::class)->handle(test()->admin, [
        'title' => 'End of first term PTA meeting', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00',
        'slot_minutes' => '10', 'booking_opens_at' => '2026-10-29T08:00', 'booking_closes_at' => '2026-11-12T18:00', 'teachers' => 'all', ...$data,
    ], $meeting);
}

it('sets up a meeting and puts it on the school calendar, moving it with the meeting', function () {
    $m = meeting();
    $event = CalendarEvent::findOrFail($m->calendar_event_id);

    expect($m->when())->toBe('Fri 13 Nov, 14:00–15:00')
        ->and($event->title)->toBe('End of first term PTA meeting')
        ->and($event->when())->toBe('Fri 13 Nov, 14:00')
        ->and($m->bookingIsOpen())->toBeFalse();

    meeting(['meets_on' => '2026-11-20', 'booking_closes_at' => '2026-11-19T18:00'], $m);
    expect(CalendarEvent::count())->toBe(1)->and($event->fresh()->starts_on->toDateString())->toBe('2026-11-20');

    $this->travelTo('2026-10-30 09:00');
    expect($m->fresh()->bookingIsOpen())->toBeTrue();
});

it('makes slots from the hours, leaving out the break', function () {
    $slots = MeetingSlots::for(meeting(['break_starts_at' => '14:20', 'break_ends_at' => '14:35']));

    expect(array_column($slots, 'start'))->toBe(['14:00', '14:10', '14:40', '14:50'])
        ->and($slots[3]['end'])->toBe('15:00');
});

it('refuses what does not add up', function (array $data, string $field) {
    try {
        meeting($data);
        $this->fail('Expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
})->with([
    'no name' => [['title' => ''], 'title'],
    'past day' => [['meets_on' => '2026-10-27'], 'meets_on'],
    'ends first' => [['ends_at' => '13:00'], 'ends_at'],
    'slot length' => [['slot_minutes' => '45'], 'slot_minutes'],
    'break outside' => [['break_starts_at' => '13:00', 'break_ends_at' => '13:30'], 'break_starts_at'],
    'half a break' => [['break_starts_at' => '14:20'], 'break_starts_at'],
    'booking closes after start' => [['booking_closes_at' => '2026-11-13T15:00'], 'booking_closes_at'],
    'booking closes first' => [['booking_opens_at' => '2026-11-12T19:00'], 'booking_closes_at'],
    'teachers' => [['teachers' => 'some'], 'teachers'],
    'no room' => [['ends_at' => '14:05'], 'slot_minutes'],
]);

it('is for staff who manage settings', function () {
    app(SaveMeeting::class)->handle(userOf($this->mrAddo), []);
})->throws(AuthorizationException::class);

describe('who meets whom', function () {
    it('gives each child their class teacher, then subject teachers when the meeting says all', function () {
        $ama = chatChild('Ama', $this->p4);

        $all = MeetingRules::forStudent(meeting(), $ama);
        expect(array_map(fn ($t) => [$t['staff']->full_name, $t['role']], $all))->toBe([
            ['Abena Asante', 'Class teacher'], ['Kojo Addo', 'Mathematics, Science'],
        ]);

        $classOnly = MeetingRules::forStudent(meeting(['teachers' => 'class', 'title' => 'Class teachers day']), $ama);
        expect(array_map(fn ($t) => $t['staff']->full_name, $classOnly))->toBe(['Abena Asante']);
    });

    it('counts the subjects of a class teacher who teaches most of them', function () {
        $p3 = chatStream('Primary 3');
        chatTeacher('Esi Badu', classOf: $p3, subjects: ['English Language', 'Mathematics', 'Science']);

        expect(MeetingRules::forStudent(meeting(), chatChild('Kwesi', $p3))[0]['role'])->toBe('Class teacher, 3 subjects');
    });

    it('lists the meeting\'s teachers, for the classes chosen only', function () {
        $p4Only = meeting(['school_class_ids' => [SchoolClass::where('name', 'Primary 4')->sole()->id]]);

        expect(MeetingRules::teachers($p4Only)->map(fn ($t) => $t['staff']->full_name)->values()->all())->toBe(['Abena Asante', 'Kojo Addo'])
            ->and(MeetingRules::teachers(meeting(['title' => 'Whole school']))->count())->toBe(3)
            ->and(MeetingRules::forStudent($p4Only, chatChild('Kwame', $this->p5)))->toBe([]);
    });
});

it('lets an administrator set up a meeting on screen', function () {
    Livewire::actingAs($this->admin)->test(Index::class)
        ->assertSee('No meetings yet')
        ->call('startCreate')->set('form.meets_on', '2026-11-13')->set('form.booking_closes_at', '2026-11-12T18:00')
        ->call('save')->assertHasNoErrors()
        ->assertSee('End of term PTA meeting')->assertSee('3 teachers')->assertSee('18 slots each');

    $this->actingAs(userOf($this->mrAddo))->get(route('meetings.index'))->assertForbidden();
});
