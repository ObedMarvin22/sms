<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Meetings\BookSlot;
use App\Actions\Meetings\MeetingRules;
use App\Actions\Meetings\RunMeetingDay;
use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SetMeetingTimes;
use App\Enums\RoleKey;
use App\Livewire\Meetings\Day;
use App\Models\PtaBooking;
use App\Models\User;
use App\Support\Meetings\MeetingDay;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 12 (PTA meetings) step 4: on the day. Now is Wed 28 Oct 2026; the meeting is Fri 13 Nov,
| slots 14:00, 14:10 … 14:50.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);

    $this->p4 = chatStream('Primary 4');
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: $this->p4);
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics']);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: chatStream('Primary 6'));
    $this->ama = chatChild('Ama', $this->p4);
    $this->esi = chatChild('Esi', $this->p4);
    $this->kwame = chatChild('Kwame', chatStream('Primary 6'));
    $this->mother = chatParent($this->ama);

    $this->meeting = app(SaveMeeting::class)->handle($this->admin, [
        'title' => 'PTA meeting', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
        'booking_opens_at' => '2026-10-27T08:00', 'booking_closes_at' => '2026-11-12T18:00', 'teachers' => 'all',
    ]);
    $this->booked = app(BookSlot::class)->book($this->mother, $this->meeting, $this->ama->id, $this->mrsAsante->id, '14:10', 'Reading at home');
});

function walkIn(string $at = '14:20', $child = null, $by = null, $teacher = null, string $family = 'Mr Mensah (father)'): PtaBooking
{
    return app(RunMeetingDay::class)->addWalkIn($by ?? userOf(test()->mrsAsante), test()->meeting, $teacher ?? test()->mrsAsante, ($child ?? test()->esi)->id, $family, $at);
}

describe('walk-ins', function () {
    it('adds a family who walks in to a free time, and logs it', function () {
        $walkIn = walkIn();

        expect($walkIn->guardian_id)->toBeNull()->and($walkIn->familyName())->toBe('Mr Mensah (father)')
            ->and(BookSlot::freeTimes($this->meeting, $this->mrsAsante))->not->toContain('14:20')
            ->and(Activity::where('event', 'walk-in')->sole()->properties['family'])->toBe('Mr Mensah (father)');
    });

    it('works after booking has closed, up to the day itself', function () {
        $this->travelTo('2026-11-13 15:30:00');
        expect(walkIn()->starts_at)->toBe('14:20:00');

        $this->travelTo('2026-11-14 08:00:00');
        expect(fn () => walkIn('14:30', $this->ama, teacher: $this->mrAddo, by: $this->admin))->toThrow(ValidationException::class, 'This meeting is over');
    });

    it('refuses a taken or blocked time, someone else\'s pupil, a second time with the teacher, and no name', function () {
        app(SetMeetingTimes::class)->handle($this->admin, $this->meeting, $this->mrsAsante, null, ['14:50']);

        expect(fn () => walkIn('14:10'))->toThrow(ValidationException::class, '14:10 is not free')
            ->and(fn () => walkIn('14:50'))->toThrow(ValidationException::class, '14:50 is not free')
            ->and(fn () => walkIn('14:20', $this->kwame))->toThrow(ValidationException::class, "Choose one of Abena Asante's pupils")
            ->and(fn () => walkIn('14:20', $this->ama))->toThrow(ValidationException::class, "Ama's family already has a time")
            ->and(fn () => walkIn(family: ' '))->toThrow(ValidationException::class, 'Write who came');
    });

    it('is for the teacher themself or staff who manage settings', function () {
        expect(fn () => walkIn(by: userOf($this->mrAddo)))->toThrow(AuthorizationException::class)
            ->and(walkIn(by: $this->admin)->staff_id)->toBe($this->mrsAsante->id);
    });

    it('offers the teacher\'s own pupils only', function () {
        expect(MeetingRules::pupilsOf($this->meeting, $this->mrsAsante)->pluck('first_name')->all())->toBe(['Ama', 'Esi'])
            ->and(MeetingRules::pupilsOf($this->meeting, $this->mrOwusu)->pluck('first_name')->all())->toBe(['Kwame']);
    });
});

describe('who came', function () {
    it('can only be marked from the meeting day', function () {
        expect(fn () => app(RunMeetingDay::class)->markAttended(userOf($this->mrsAsante), $this->booked, true))
            ->toThrow(ValidationException::class, 'on the day of the meeting');
    });

    it('marks and unmarks a family, logging each change', function () {
        $this->travelTo('2026-11-13 14:12:00');
        $day = app(RunMeetingDay::class);

        expect($day->markAttended(userOf($this->mrsAsante), $this->booked, true)->attended_at)->not->toBeNull();
        $day->markAttended(userOf($this->mrsAsante), $this->booked, true); // no change, no second entry
        expect($day->markAttended(userOf($this->mrsAsante), $this->booked, false)->attended_at)->toBeNull()
            ->and(Activity::where('log_name', 'meetings')->whereIn('event', ['attended', 'not-attended'])->pluck('event')->all())->toBe(['attended', 'not-attended']);
    });
});

describe('the school cancelling', function () {
    it('frees the time after booking has closed, and logs it', function () {
        $this->travelTo('2026-11-13 09:00:00');
        app(RunMeetingDay::class)->cancel($this->admin, $this->booked);

        expect(PtaBooking::count())->toBe(0)
            ->and(Activity::where('event', 'cancelled')->sole()->properties['by_school'])->toBeTrue();
    });

    it('keeps a family who came on the list', function () {
        $this->travelTo('2026-11-13 14:12:00');
        app(RunMeetingDay::class)->markAttended($this->admin, $this->booked, true);

        expect(fn () => app(RunMeetingDay::class)->cancel($this->admin, $this->booked->fresh()))->toThrow(ValidationException::class, 'This family came');
    });
});

describe('the screen', function () {
    it('shows a teacher their list, and lets them add a walk-in and tick who came', function () {
        $this->travelTo('2026-11-13 14:00:00');

        Livewire::actingAs(userOf($this->mrsAsante))->test(Day::class, ['meeting' => $this->meeting->id])
            ->assertSee('Ama Owusu')->assertSee('Akosua Owusu')->assertSee('About: Reading at home')
            ->call('startWalkIn', '14:30')->assertSee('Esi Owusu')
            ->set('walkInStudent', (string) $this->esi->id)->set('walkInName', 'Mr Mensah (father)')->call('addWalkIn')
            ->assertHasNoErrors()->assertSee('walk-in')
            ->call('toggleCame', $this->booked->id)->assertSee('Came');

        expect($this->booked->fresh()->attended_at)->not->toBeNull()
            ->and(PtaBooking::where('starts_at', '14:30:00')->sole()->walk_in_name)->toBe('Mr Mensah (father)');
    });

    it('keeps a teacher to their own list, and out of a meeting they are not at', function () {
        Livewire::actingAs(userOf($this->mrAddo))->withQueryParams(['teacher' => $this->mrsAsante->id])
            ->test(Day::class, ['meeting' => $this->meeting->id])
            ->assertSet('teacherId', (string) $this->mrAddo->id)->assertDontSee('Akosua Owusu');

        $p6Only = app(SaveMeeting::class)->handle($this->admin, [
            'title' => 'Primary 6 meeting', 'meets_on' => '2026-11-20', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
            'booking_opens_at' => '2026-10-27T08:00', 'booking_closes_at' => '2026-11-19T18:00', 'teachers' => 'all',
            'school_class_ids' => [chatStream('Primary 6')->school_class_id],
        ]);
        Livewire::actingAs(userOf($this->mrAddo))->test(Day::class, ['meeting' => $p6Only->id])->assertForbidden();
    });

    it('shows the head every teacher with their counts', function () {
        walkIn();

        Livewire::actingAs($this->admin)->test(Day::class, ['meeting' => $this->meeting->id])
            ->assertSet('teacherId', '')
            ->assertSeeInOrder(['Booked in the app', '1', 'Walk-ins', '1', 'Families seen', '0'])
            ->assertSee('Abena Asante')->assertSee('Kojo Addo')->assertSee('Kofi Owusu')
            ->call('show', $this->mrsAsante->id)->assertSee('Mr Mensah (father)');
    });
});

describe('the print-out', function () {
    it('gives a teacher their own list, and the head every list', function () {
        $this->actingAs(userOf($this->mrsAsante))->get(route('meetings.day.pdf', ['meeting' => $this->meeting->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs(userOf($this->mrOwusu))->get(route('meetings.day.pdf', ['meeting' => $this->meeting->id, 'teacher' => $this->mrsAsante->id]))
            ->assertOk(); // their own list, whatever they ask for
        $this->actingAs($this->admin)->get(route('meetings.day.pdf', ['meeting' => $this->meeting->id]))->assertOk();
    });

    it('lists each slot with the family, topic and a tick box', function () {
        $html = view('pdf.meeting-day', [
            'school' => $this->school, 'logo' => null, 'meeting' => $this->meeting,
            'pages' => [['staff' => $this->mrsAsante, 'location' => 'Primary 4A', 'rows' => MeetingDay::rows($this->meeting, $this->mrsAsante)]],
        ])->render();

        expect($html)->toContain('Ama Owusu')->toContain('Akosua Owusu')->toContain('Reading at home')->toContain('Primary 4A')
            ->and(substr_count($html, '>Free<'))->toBe(5);
    });
});
