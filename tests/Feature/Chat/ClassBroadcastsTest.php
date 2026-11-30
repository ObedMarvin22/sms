<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Announcements\SendAnnouncement;
use App\Actions\Chat\AnnouncementReplyOptions;
use App\Actions\Chat\OpenChatThread;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\RoleKey;
use App\Livewire\Announcements\Index as Announcements;
use App\Livewire\Chat\Inbox;
use App\Models\Announcement;
use App\Models\Guardian;
use App\Models\User;
use Livewire\Livewire;

/*
| Sprint 7 step 5: class broadcasts. A class teacher's announcement to their class is one-way;
| parents reply privately in a conversation with that teacher.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);
    $this->teacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->mother = chatParent($this->ama);
    chatParent($this->kofi); // the same mother has a child in Primary 5 too

    $this->head = User::factory()->for($this->school)->withTwoFactor()->create(['name' => 'Head Teacher']);
    $this->head->assignRole(RoleKey::Headteacher->value);
});

function classNotice(User $by, array $streams, string $audience = 'streams'): Announcement
{
    return app(SendAnnouncement::class)->handle($by, [
        'title' => 'Trip to the zoo', 'body' => 'Friday. Bring a packed lunch.', 'audience' => $audience,
        'stream_ids' => array_map(fn ($s) => (string) $s->id, $streams),
    ]);
}

function asParentApp(Guardian $guardian): void
{
    test()->withToken(app(IssueParentToken::class)->handle(User::findOrFail($guardian->user_id), 'test'));
}

it('offers a private reply to the class teacher, only for the child the notice was for', function () {
    $notice = classNotice(userOf($this->teacher), [$this->p4]);

    expect(app(AnnouncementReplyOptions::class)->handle($this->mother, $notice))->toBe([[
        'child_id' => $this->ama->id, 'child_name' => 'Ama',
        'teacher_id' => $this->teacher->id, 'teacher_name' => 'Yaw Mensah', 'thread_id' => null,
    ]]);
});

it('points at the existing conversation when there is one', function () {
    $thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->teacher);
    $notice = classNotice(userOf($this->teacher), [$this->p4]);

    expect(app(AnnouncementReplyOptions::class)->handle($this->mother, $notice)[0]['thread_id'])->toBe($thread->id);
});

it("offers no reply on the office's whole-school notices", function () {
    $notice = classNotice($this->head, [], 'school');

    expect(app(AnnouncementReplyOptions::class)->handle($this->mother, $notice))->toBe([]);
});

it('sends reply_to in the parent API for one announcement, not in the list', function () {
    $notice = classNotice(userOf($this->teacher), [$this->p4]);
    asParentApp($this->mother);

    $this->getJson("http://greenhill.localhost/api/v1/announcements/{$notice->id}")->assertOk()
        ->assertJsonPath('data.reply_to.0.teacher_name', 'Yaw Mensah')
        ->assertJsonPath('data.reply_to.0.child_id', $this->ama->id);
    $this->getJson('http://greenhill.localhost/api/v1/announcements')->assertOk()
        ->assertJsonMissingPath('data.0.reply_to');
});

it("opens Announcements' form from Messages, with the teacher's class chosen", function () {
    $this->actingAs(userOf($this->teacher));

    Livewire::test(Inbox::class)->assertSeeHtml('data-test="message-class"');
    Livewire::withQueryParams(['new' => 1])->test(Announcements::class)
        ->assertSet('form.stream_ids', [(string) $this->p4->id]);
});

it('hides "Message the class" from a subject teacher with no class', function () {
    $this->actingAs(userOf(chatTeacher('Efua Darko', teaches: $this->p4, subjects: ['Mathematics'])));

    Livewire::test(Inbox::class)->assertDontSeeHtml('data-test="message-class"');
});
