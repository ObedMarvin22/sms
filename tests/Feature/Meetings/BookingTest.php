<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Meetings\BookSlot;
use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SetMeetingTimes;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Models\Guardian;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
| Sprint 12 (PTA meetings) step 3: parents book times in the app. Now is Wed 28 Oct 2026, 09:00;
| booking is open until Thu 12 Nov, 18:00; the meeting is Fri 13 Nov, slots 14:00, 14:10 … 14:50.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);

    $this->p4 = chatStream('Primary 4');
    $this->p6 = chatStream('Primary 6');
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: $this->p4);
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: $this->p4, subjects: ['Mathematics']);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: $this->p6);
    $this->ama = chatChild('Ama', $this->p4);
    $this->kwame = chatChild('Kwame', $this->p6);
    $this->esi = chatChild('Esi', $this->p4);
    $this->mother = chatParent($this->ama);
    chatParent($this->kwame); // the same mother: two children, two classes
    $this->otherMother = chatParent($this->esi, '+233244000222', name: 'Efua Mensah');

    $this->meeting = app(SaveMeeting::class)->handle($this->admin, [
        'title' => 'PTA meeting', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
        'booking_opens_at' => '2026-10-27T08:00', 'booking_closes_at' => '2026-11-12T18:00', 'teachers' => 'all',
    ]);
});

function book($child, $teacher, string $at, ?Guardian $by = null, string $topic = ''): PtaBooking
{
    return app(BookSlot::class)->book($by ?? test()->mother, test()->meeting, $child->id, $teacher->id, $at, $topic);
}

describe('booking', function () {
    it('books a time with each of a child\'s teachers, with a topic, and logs it', function () {
        $booking = book($this->ama, $this->mrsAsante, '14:10', topic: 'Reading at home');
        book($this->ama, $this->mrAddo, '14:30');

        expect($booking->starts_at)->toBe('14:10:00')->and($booking->topic)->toBe('Reading at home')
            ->and($booking->guardian_id)->toBe($this->mother->id)
            ->and(BookSlot::freeTimes($this->meeting, $this->mrsAsante))->not->toContain('14:10')
            ->and(Activity::where(['log_name' => 'meetings', 'event' => 'booked'])->count())->toBe(2);
    });

    it('never lets a slot be booked twice', function () {
        book($this->ama, $this->mrsAsante, '14:10');

        expect(fn () => book($this->esi, $this->mrsAsante, '14:10', $this->otherMother))->toThrow(ValidationException::class, 'not free at 14:10');

        // And the database itself refuses a second family in the slot.
        expect(fn () => PtaBooking::create(['pta_meeting_id' => $this->meeting->id, 'staff_id' => $this->mrsAsante->id, 'starts_at' => '14:10:00', 'student_id' => $this->esi->id]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('never puts a parent in two places at once, even for different children', function () {
        book($this->ama, $this->mrsAsante, '14:10');

        expect(fn () => book($this->kwame, $this->mrOwusu, '14:10'))->toThrow(ValidationException::class, 'You are with Abena Asante at 14:10')
            ->and(fn () => book($this->ama, $this->mrAddo, '14:10'))->toThrow(ValidationException::class, 'You are with Abena Asante at 14:10')
            ->and(book($this->kwame, $this->mrOwusu, '14:20')->starts_at)->toBe('14:20:00');
    });

    it('gives each child one time per teacher', function () {
        book($this->ama, $this->mrsAsante, '14:10');

        expect(fn () => book($this->ama, $this->mrsAsante, '14:40'))->toThrow(ValidationException::class, 'already have a time with Abena Asante for Ama');
    });

    it('refuses a teacher who is not the child\'s, a time that is not a slot, and a blocked time', function () {
        app(SetMeetingTimes::class)->handle($this->admin, $this->meeting, $this->mrsAsante, null, ['14:50']);

        expect(fn () => book($this->ama, $this->mrOwusu, '14:10'))->toThrow(ValidationException::class, 'not meeting Ama\'s parents')
            ->and(fn () => book($this->ama, $this->mrsAsante, '14:05'))->toThrow(ValidationException::class, 'Choose one of the times shown')
            ->and(fn () => book($this->ama, $this->mrsAsante, '14:50'))->toThrow(ValidationException::class, 'not free at 14:50');
    });

    it('is only for the parent\'s own children, and not for contact-only links', function () {
        expect(fn () => book($this->esi, $this->mrsAsante, '14:10'))->toThrow(ModelNotFoundException::class);

        $uncle = chatParent($this->ama, '+233244000333', GuardianAccess::None, 'Yaw Owusu');
        expect(fn () => book($this->ama, $this->mrsAsante, '14:10', $uncle))->toThrow(ModelNotFoundException::class);
    });

    it('refuses booking before it opens and after it closes', function () {
        $this->travelTo('2026-10-27 07:59:00');
        expect(fn () => book($this->ama, $this->mrsAsante, '14:10'))->toThrow(ValidationException::class, 'Booking opens Tue 27 Oct at 08:00');

        $this->travelTo('2026-11-12 18:00:00');
        expect(fn () => book($this->ama, $this->mrsAsante, '14:10'))->toThrow(ValidationException::class, 'Booking has closed');

        expect(PtaBooking::count())->toBe(0);
    });
});

describe('changing and cancelling', function () {
    it('moves a booking to another free time, keeping the topic, and frees the old one', function () {
        $booking = book($this->ama, $this->mrsAsante, '14:10', topic: 'Reading at home');
        book($this->esi, $this->mrsAsante, '14:20', $this->otherMother);

        expect(fn () => app(BookSlot::class)->move($this->mother, $booking, '14:20'))->toThrow(ValidationException::class, 'not free at 14:20');

        $moved = app(BookSlot::class)->move($this->mother, $booking, '14:40');
        expect($moved->fresh()->starts_at)->toBe('14:40:00')->and($moved->topic)->toBe('Reading at home')
            ->and(BookSlot::freeTimes($this->meeting, $this->mrsAsante))->toContain('14:10')
            ->and(Activity::where('event', 'moved')->sole()->properties->all())->toEqual(['from' => '14:10', 'to' => '14:40']);
    });

    it('will not move a booking onto a time the parent is already with another teacher', function () {
        $booking = book($this->ama, $this->mrsAsante, '14:10');
        book($this->kwame, $this->mrOwusu, '14:30');

        expect(fn () => app(BookSlot::class)->move($this->mother, $booking, '14:30'))->toThrow(ValidationException::class, 'You are with Kofi Owusu at 14:30');
    });

    it('cancels, frees the time and logs it', function () {
        $booking = book($this->ama, $this->mrsAsante, '14:10');
        app(BookSlot::class)->cancel($this->mother, $booking);

        expect(PtaBooking::count())->toBe(0)
            ->and(Activity::where('event', 'cancelled')->sole()->properties['starts_at'])->toBe('14:10');
    });

    it('lets only the parent who booked change it, and only while booking is open', function () {
        $booking = book($this->ama, $this->mrsAsante, '14:10');

        expect(fn () => app(BookSlot::class)->cancel($this->otherMother, $booking))->toThrow(NotFoundHttpException::class);

        $this->travelTo('2026-11-12 18:30:00');
        expect(fn () => app(BookSlot::class)->move($this->mother, $booking, '14:40'))->toThrow(ValidationException::class, 'Booking has closed')
            ->and(fn () => app(BookSlot::class)->cancel($this->mother, $booking))->toThrow(ValidationException::class, 'Booking has closed')
            ->and(PtaBooking::count())->toBe(1);
    });
});

describe('editing a meeting with bookings', function () {
    function editMeeting(array $data): PtaMeeting
    {
        return app(SaveMeeting::class)->handle(test()->admin, [
            'title' => 'PTA meeting', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
            'booking_opens_at' => '2026-10-27T08:00', 'booking_closes_at' => '2026-11-12T18:00', 'teachers' => 'all', ...$data,
        ], test()->meeting);
    }

    it('keeps the day and every booked time', function () {
        book($this->ama, $this->mrsAsante, '14:10');

        expect(fn () => editMeeting(['meets_on' => '2026-11-20']))->toThrow(ValidationException::class, "the day can't change")
            ->and(fn () => editMeeting(['slot_minutes' => '15']))->toThrow(ValidationException::class, 'Parents have booked 14:10')
            ->and(fn () => editMeeting(['starts_at' => '14:20']))->toThrow(ValidationException::class, 'Parents have booked 14:10')
            ->and(editMeeting(['title' => 'Term 1 PTA meeting', 'ends_at' => '16:00'])->title)->toBe('Term 1 PTA meeting');
    });
});

describe('the parent app', function () {
    beforeEach(function () {
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));
    });

    it('lists each child\'s teachers with their free times, and the parent\'s own times', function () {
        app(SetMeetingTimes::class)->handle($this->admin, $this->meeting, $this->mrsAsante, 'Primary 4A classroom', ['14:50']);
        book($this->esi, $this->mrsAsante, '14:00', $this->otherMother);
        book($this->ama, $this->mrsAsante, '14:10', topic: 'Reading at home');

        $response = $this->getJson('http://greenhill.localhost/api/v1/meetings')->assertOk()
            ->assertJsonPath('data.0.title', 'PTA meeting')
            ->assertJsonPath('data.0.when', 'Fri 13 Nov, 14:00–15:00')
            ->assertJsonPath('data.0.booking', 'open')
            ->assertJsonPath('data.0.busy.14:10', 'Abena Asante')
            ->assertJsonPath('data.0.children.0.name', 'Ama')
            ->assertJsonPath('data.0.children.1.name', 'Kwame')
            ->assertJsonPath('data.0.children.0.teachers.0.name', 'Abena Asante')
            ->assertJsonPath('data.0.children.0.teachers.0.role', 'Class teacher')
            ->assertJsonPath('data.0.children.0.teachers.0.location', 'Primary 4A classroom')
            ->assertJsonPath('data.0.children.0.teachers.0.booking.topic', 'Reading at home')
            ->assertJsonPath('data.0.children.0.teachers.0.booking.mine', true)
            ->assertJsonPath('data.0.children.0.teachers.1.role', 'Mathematics');

        expect($response->json('data.0.children.0.teachers.0.free'))->toBe(['14:20', '14:30', '14:40'])
            ->and($response->json('data.0.children.1.teachers.0.free'))->toHaveCount(6);
    });

    it('shows nothing for a meeting that is not for the family\'s classes, or is past', function () {
        app(SaveMeeting::class)->handle($this->admin, [
            'title' => 'Primary 2 meeting', 'meets_on' => '2026-11-14', 'starts_at' => '09:00', 'ends_at' => '10:00', 'slot_minutes' => '10',
            'booking_opens_at' => '2026-10-27T08:00', 'booking_closes_at' => '2026-11-13T18:00', 'teachers' => 'all',
            'school_class_ids' => [chatStream('Primary 2')->school_class_id],
        ]);
        $this->getJson('http://greenhill.localhost/api/v1/meetings')->assertJsonCount(1, 'data');

        $this->travelTo('2026-11-15 09:00:00');
        $this->getJson('http://greenhill.localhost/api/v1/meetings')->assertJsonCount(0, 'data');
    });

    it('books, moves and cancels, with field errors', function () {
        $id = $this->postJson("http://greenhill.localhost/api/v1/meetings/{$this->meeting->id}/bookings", [
            'student_id' => $this->ama->id, 'staff_id' => $this->mrsAsante->id, 'starts_at' => '14:10', 'topic' => 'Reading at home',
        ])->assertCreated()->assertJsonPath('data.teacher', 'Abena Asante')->json('data.id');

        $this->postJson("http://greenhill.localhost/api/v1/meetings/{$this->meeting->id}/bookings", [
            'student_id' => $this->kwame->id, 'staff_id' => $this->mrOwusu->id, 'starts_at' => '14:10',
        ])->assertUnprocessable()->assertJsonValidationErrors(['starts_at' => 'You are with Abena Asante at 14:10']);

        $this->patchJson("http://greenhill.localhost/api/v1/meeting-bookings/{$id}", ['starts_at' => '14:30'])->assertOk()->assertJsonPath('data.starts_at', '14:30');
        $this->deleteJson("http://greenhill.localhost/api/v1/meeting-bookings/{$id}")->assertOk();

        expect(PtaBooking::count())->toBe(0);
    });

    it('does not reach another family\'s booking', function () {
        $theirs = book($this->esi, $this->mrsAsante, '14:10', $this->otherMother);

        $this->deleteJson("http://greenhill.localhost/api/v1/meeting-bookings/{$theirs->id}")->assertNotFound();
        $this->patchJson("http://greenhill.localhost/api/v1/meeting-bookings/{$theirs->id}", ['starts_at' => '14:30'])->assertNotFound();
        expect($theirs->fresh()->starts_at)->toBe('14:10:00');
    });
});
