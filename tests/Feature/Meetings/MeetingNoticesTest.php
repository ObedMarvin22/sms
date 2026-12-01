<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Meetings\BookSlot;
use App\Actions\Meetings\RunMeetingDay;
use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SendMeetingNotices;
use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Sms\SetSmsSettings;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\PtaMeetingNotice;
use Illuminate\Support\Facades\Notification;

/*
| Sprint 12 (PTA meetings) step 5: notices. Now is Wed 28 Oct 2026, 09:00. Booking opens Thu 29
| Oct, 08:00 and closes Thu 12 Nov, 12:00; the meeting is Fri 13 Nov, 14:00–15:00.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->admin = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->admin->assignRole(RoleKey::Administrator->value);

    $this->p4 = chatStream('Primary 4');
    $this->p6 = chatStream('Primary 6');
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: $this->p4);
    $this->mrOwusu = chatTeacher('Kofi Owusu', classOf: $this->p6);
    $this->ama = chatChild('Ama', $this->p4);
    $this->kwame = chatChild('Kwame', $this->p6);
    $this->esi = chatChild('Esi', $this->p4);
    $this->yaw = chatChild('Yaw', chatStream('Primary 2'));
    $this->mother = chatParent($this->ama);
    chatParent($this->kwame);
    $this->otherMother = chatParent($this->esi, '+233244000222', name: 'Efua Mensah');
    $this->uncle = chatParent($this->esi, '+233244000333', GuardianAccess::None, 'Yaw Mensah');
    $this->p2Father = chatParent($this->yaw, '+233244000444', name: 'Kwesi Boateng');

    $this->meeting = app(SaveMeeting::class)->handle($this->admin, [
        'title' => 'PTA meeting', 'meets_on' => '2026-11-13', 'starts_at' => '14:00', 'ends_at' => '15:00', 'slot_minutes' => '10',
        'booking_opens_at' => '2026-10-29T08:00', 'booking_closes_at' => '2026-11-12T12:00', 'teachers' => 'class',
        'school_class_ids' => [$this->p4->school_class_id, $this->p6->school_class_id],
    ]);
});

function sendNotices(): int
{
    return app(SendMeetingNotices::class)->handle();
}

function bookTimes(): void
{
    $t = test();
    $t->travelTo('2026-11-01 10:00:00');
    app(BookSlot::class)->book($t->mother, $t->meeting, $t->kwame->id, $t->mrOwusu->id, '14:30');
    app(BookSlot::class)->book($t->mother, $t->meeting, $t->ama->id, $t->mrsAsante->id, '14:10');
    app(BookSlot::class)->book($t->otherMother, $t->meeting, $t->esi->id, $t->mrsAsante->id, '14:00');
}

it('tells each family with a child at the meeting once booking opens, once', function () {
    Notification::fake();
    expect(sendNotices())->toBe(0);

    $this->travelTo('2026-10-29 08:05:00');
    expect(sendNotices())->toBe(2)->and(sendNotices())->toBe(0);

    Notification::assertSentToTimes($this->mother, PtaMeetingNotice::class, 1); // two children, one notice
    Notification::assertSentTo($this->otherMother, PtaMeetingNotice::class, fn ($n) => $n->reason === 'open'
        && $n->message() === 'PTA meeting on Fri 13 Nov, 14:00–15:00. Book a time with your child\'s teachers in the app by Thu 12 Nov, 12:00.');
    Notification::assertNotSentTo([$this->uncle, $this->p2Father], PtaMeetingNotice::class);
});

it('reminds each parent of their times the evening before, once', function () {
    bookTimes();
    app(RunMeetingDay::class)->addWalkIn($this->admin, $this->meeting, $this->mrOwusu, chatChild('Kofi', $this->p6)->id, 'Mr Asare', '14:00'); // no notice for a walk-in
    Notification::fake();

    $this->travelTo('2026-11-12 17:59:00');
    sendNotices();
    Notification::assertNothingSent();

    $this->travelTo('2026-11-12 18:00:00');
    expect(sendNotices())->toBe(2)->and(sendNotices())->toBe(0);
    Notification::assertSentTo($this->mother, PtaMeetingNotice::class, fn ($n) => $n->reason === 'evening'
        && $n->message() === 'PTA meeting tomorrow. Your times: 14:10 with Abena Asante (Ama); 14:30 with Kofi Owusu (Kwame).');
    expect(SmsMessage::where('event', 'meeting_reminder')->count())->toBe(0); // SMS is off unless the school turns it on
});

it('sends the evening reminder by SMS too when the school turned it on', function () {
    app(SetSmsSettings::class)->handle($this->school, ['meeting_reminder'], '50');
    bookTimes();
    $this->travelTo('2026-11-12 19:30:00');
    sendNotices();

    expect(SmsMessage::where('event', 'meeting_reminder')->pluck('to')->sort()->values()->all())->toBe(['+233244000111', '+233244000222'])
        ->and(SmsMessage::where('to', '+233244000111')->sole()->message)->toStartWith("{$this->school->name}: PTA meeting tomorrow.");
});

it('skips the evening reminder if the scheduler missed the evening', function () {
    bookTimes();
    Notification::fake();
    $this->travelTo('2026-11-13 09:00:00');
    sendNotices();

    Notification::assertNotSentTo($this->mother, PtaMeetingNotice::class, fn ($n) => $n->reason === 'evening');
});

it('reminds each parent an hour before their first time, once, and not after it has started', function () {
    bookTimes();
    Notification::fake();

    $this->travelTo('2026-11-13 13:05:00');
    expect(sendNotices())->toBe(1); // only Efua Mensah, whose time is 14:00
    Notification::assertSentTo($this->otherMother, PtaMeetingNotice::class, fn ($n) => $n->reason === 'hour' && $n->message() === 'PTA meeting today. Your times: 14:00 with Abena Asante (Esi).');

    $this->travelTo('2026-11-13 13:10:00');
    expect(sendNotices())->toBe(1)->and(sendNotices())->toBe(0);
    Notification::assertSentTo($this->mother, PtaMeetingNotice::class, fn ($n) => $n->reason === 'hour');
});

it('sends nothing an hour before when the parent\'s time has already started', function () {
    bookTimes();
    Notification::fake();
    $this->travelTo('2026-11-13 14:15:00');
    sendNotices();

    Notification::assertNotSentTo($this->mother, PtaMeetingNotice::class, fn ($n) => $n->reason === 'hour');
});

it('runs for every school from the scheduler', function () {
    Notification::fake();
    $this->travelTo('2026-10-29 08:05:00');

    $this->artisan('meetings:notices')->expectsOutputToContain('Sent 2 PTA meeting notices.')->assertSuccessful();
});

it('opens PTA meetings from the notice in the app', function () {
    $this->travelTo('2026-10-29 08:05:00');
    sendNotices();
    $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

    $this->getJson('http://greenhill.localhost/api/v1/notifications')->assertOk()
        ->assertJsonPath('data.0.kind', 'meeting')
        ->assertJsonPath('data.0.message', 'PTA meeting on Fri 13 Nov, 14:00–15:00. Book a time with your child\'s teachers in the app by Thu 12 Nov, 12:00.');
});
