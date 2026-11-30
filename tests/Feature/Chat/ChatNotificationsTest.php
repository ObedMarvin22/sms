<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Chat\FollowUpChats;
use App\Actions\Chat\MarkChatThreadRead;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\Chat\SetQuietHours;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\ChatSide;
use App\Enums\SmsEvent;
use App\Enums\SmsStatus;
use App\Jobs\NotifyChatMessage;
use App\Livewire\Chat\Inbox;
use App\Models\ChatMessage;
use App\Models\Guardian;
use App\Models\MessageCreditEntry;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\ChatMessageReceived;
use App\Notifications\UnreadChatMessages;
use App\Services\Sms\SmsGateway;
use App\Support\Chat\QuietHours;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\Fakes\FakeSmsGateway;

/*
| Sprint 7 step 6: chat notifications. Web push to the other side's devices; teachers' quiet
| hours; an email to teachers about messages unread for an hour; the urgent-message SMS.
*/

beforeEach(function () {
    $this->school = setUpChatSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->teacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->teacherUser = userOf($this->teacher);
    $this->teacherUser->forceFill(['email' => 'yaw@greenhill.test'])->save();
    $this->mother = chatParent($this->ama);
    $this->thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->teacher);

    $this->sms = new FakeSmsGateway;
    app()->instance(SmsGateway::class, $this->sms);
});

function subscribe(Guardian|User $who): void
{
    $who->updatePushSubscription('https://push.example.test/'.uniqid(), 'p256dh-key', 'auth-token', 'aes128gcm');
}

function fromParent(string $body = 'Hello'): ChatMessage
{
    return app(SendChatMessage::class)->handle(test()->thread->fresh(), userOf(test()->mother), $body);
}

function fromTeacher(string $body = 'Hello', bool $urgent = false): ChatMessage
{
    return app(SendChatMessage::class)->handle(test()->thread->fresh(), test()->teacherUser, $body, urgent: $urgent);
}

describe('quiet hours', function () {
    it('runs over midnight and keeps weekends quiet', function (string $at, bool $quiet) {
        expect(QuietHours::from(null)->isQuietAt(CarbonImmutable::parse($at)))->toBe($quiet);
    })->with([
        'Wed 17:59' => ['2026-10-28 17:59', false],
        'Wed 18:00' => ['2026-10-28 18:00', true],
        'Thu 06:59' => ['2026-10-29 06:59', true],
        'Thu 07:00' => ['2026-10-29 07:00', false],
        'Sat noon' => ['2026-10-31 12:00', true],
    ]);

    it("lets a teacher set their own, or go back to the school's", function () {
        app(SetQuietHours::class)->handle($this->teacher, ['start' => '20:00', 'end' => '06:00', 'weekends' => false]);
        expect($this->teacher->fresh()->chat_quiet_hours)->toEqual(['start' => '20:00', 'end' => '06:00', 'weekends' => false]); // JSON keys come back reordered

        app(SetQuietHours::class)->handle($this->teacher, null);
        expect($this->teacher->fresh()->chat_quiet_hours)->toBeNull();
    });

    it('refuses a time that is not HH:MM', function () {
        app(SetQuietHours::class)->handle($this->teacher, ['start' => '8pm', 'end' => '07:00']);
    })->throws(ValidationException::class);
});

describe('web push', function () {
    it('queues the push after sending', function () {
        Queue::fake();
        $message = fromParent();

        Queue::assertPushed(NotifyChatMessage::class, fn (NotifyChatMessage $job) => $job->messageId === $message->id && $job->schoolId() === $this->school->id);
    });

    it("pushes a teacher's message to the parent's devices, without what it says", function () {
        Notification::fake();
        subscribe($this->mother);

        fromTeacher('Ama did well today');

        Notification::assertSentTo($this->mother, ChatMessageReceived::class, function (ChatMessageReceived $n, array $channels) {
            $push = $n->toWebPush($this->mother, $n)->toArray();

            return $channels === [WebPushChannel::class]
                && $push['title'] === 'New message from Yaw Mensah'
                && ! str_contains($push['body'], 'did well')
                && $push['data']['url'] === "/parent#/messages/{$this->thread->id}";
        });
    });

    it("pushes a parent's message to the teacher, except in quiet hours", function () {
        Notification::fake();
        subscribe($this->teacherUser);

        fromParent();
        Notification::assertSentTo($this->teacherUser, ChatMessageReceived::class);

        Notification::fake();
        $this->travelTo('2026-10-28 19:30:00');
        fromParent('Evening question');
        Notification::assertNothingSent();
    });

    it('sends nothing to someone with no device turned on', function () {
        Notification::fake();
        fromTeacher();
        fromParent();

        Notification::assertNothingSent();
    });
});

describe('teachers: unread after an hour', function () {
    it('emails once per message, an hour after, naming the family not the message', function () {
        Notification::fake();
        fromParent('Private matter');

        $this->travel(59)->minutes();
        expect(app(FollowUpChats::class)->handle()['emails'])->toBe(0);

        $this->travel(2)->minutes();
        expect(app(FollowUpChats::class)->handle()['emails'])->toBe(1);
        Notification::assertSentTo($this->teacherUser, UnreadChatMessages::class, function (UnreadChatMessages $n) {
            $mail = $n->toMail($this->teacherUser)->render();

            return $n->conversations === [['guardian' => 'Akosua Owusu', 'child' => 'Ama', 'unread' => 1]]
                && ! str_contains((string) $mail, 'Private matter');
        });

        expect(app(FollowUpChats::class)->handle()['emails'])->toBe(0); // not twice
    });

    it('sends nothing once the teacher has read it', function () {
        Notification::fake();
        fromParent();
        app(MarkChatThreadRead::class)->handle($this->thread->fresh(), $this->teacherUser);

        $this->travel(2)->hours();
        expect(app(FollowUpChats::class)->handle()['emails'])->toBe(0);
    });

    it('waits until the quiet hours end', function () {
        Notification::fake();
        $this->travelTo('2026-10-28 17:30:00');
        fromParent();

        $this->travelTo('2026-10-28 19:00:00');
        expect(app(FollowUpChats::class)->handle()['emails'])->toBe(0);

        $this->travelTo('2026-10-29 07:05:00');
        expect(app(FollowUpChats::class)->handle()['emails'])->toBe(1);
    });
});

describe('urgent messages', function () {
    beforeEach(fn () => MessageCreditEntry::factory()->for($this->school)->create(['units' => 10]));

    it('texts the parent once if it is unread after the school delay, never the message itself', function () {
        fromTeacher('Ama has a high fever, please come', urgent: true);

        $this->travel(29)->minutes();
        expect(app(FollowUpChats::class)->handle()['sms'])->toBe(0);

        $this->travel(2)->minutes();
        expect(app(FollowUpChats::class)->handle()['sms'])->toBe(1)
            ->and(app(FollowUpChats::class)->handle()['sms'])->toBe(0);

        $sms = SmsMessage::sole();
        expect($sms->to)->toBe('+233244000111')
            ->and($sms->event)->toBe(SmsEvent::UrgentChat->value)
            ->and($sms->message)->toContain('Yaw Mensah sent you an urgent message about Ama')
            ->and($sms->message)->not->toContain('fever')
            ->and(ChatMessage::sole()->sms_sent_at)->not->toBeNull();
    });

    it('sends no SMS once the parent has read it, or for a normal message', function () {
        fromTeacher('Please call me', urgent: true);
        app(MarkChatThreadRead::class)->handle($this->thread->fresh(), userOf($this->mother));
        fromTeacher('Not urgent');

        $this->travel(1)->hours();
        expect(app(FollowUpChats::class)->handle()['sms'])->toBe(0);
    });

    it('records "not sent" without credit, and does not try again', function () {
        MessageCreditEntry::query()->delete();
        fromTeacher('Urgent', urgent: true);

        $this->travel(1)->hours();
        app(FollowUpChats::class)->handle();
        app(FollowUpChats::class)->handle();

        expect(SmsMessage::sole()->status)->toBe(SmsStatus::NotSent);
    });

    it('lets only teachers mark a message urgent', function () {
        app(SendChatMessage::class)->handle($this->thread->fresh(), userOf($this->mother), 'Hi', urgent: true);
    })->throws(AuthorizationException::class);

    it('sends urgent from the inbox', function () {
        $this->actingAs($this->teacherUser);

        Livewire::withQueryParams(['thread' => $this->thread->id])->test(Inbox::class)
            ->assertSee('unread after 30 minutes')
            ->set('body', 'Please call the office')
            ->set('urgent', true)
            ->call('send')
            ->assertSet('urgent', false);

        expect(ChatMessage::sole()->urgent)->toBeTrue();
    });
});

describe('turning push on', function () {
    it('stores a parent phone subscription through the API, and removes it', function () {
        $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));
        $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123';

        $this->postJson('http://greenhill.localhost/api/v1/push-subscriptions', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'k', 'auth' => 'a']])->assertCreated();
        expect($this->mother->pushSubscriptions()->pluck('endpoint')->all())->toBe([$endpoint]);

        $this->deleteJson('http://greenhill.localhost/api/v1/push-subscriptions', ['endpoint' => $endpoint])->assertOk();
        expect($this->mother->pushSubscriptions()->count())->toBe(0);
    });

    it('refuses an endpoint that is not https', function () {
        $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

        $this->postJson('http://greenhill.localhost/api/v1/push-subscriptions', ['endpoint' => 'http://evil.test/x', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
            ->assertUnprocessable();
    });

    it("stores a teacher's browser subscription", function () {
        $this->actingAs($this->teacherUser)
            ->postJson('http://greenhill.localhost/push-subscriptions', ['endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/x', 'keys' => ['p256dh' => 'k', 'auth' => 'a']])
            ->assertCreated();

        expect($this->teacherUser->pushSubscriptions()->count())->toBe(1);
    });
});

it('lets the guardian side read its own unread count after a teacher message', function () {
    fromTeacher();

    expect($this->thread->fresh()->unreadCountFor(ChatSide::Guardian))->toBe(1);
});
