<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Staff\MarkStaffLeft;
use App\Enums\GuardianAccess;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\User;

/*
| Sprint 7 step 3: the parent's side of chat over /api/v1. Only the guardian's own threads,
| teachers by name and role only (no phone or email), polling with ?after, read marks.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);

    $this->classTeacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->classTeacher->forceFill(['phone' => '+233200000001', 'email' => 'yaw@greenhill.test'])->save();
    $this->mathsTeacher = chatTeacher('Efua Darko', teaches: $this->p4, subjects: ['Mathematics', 'Science']);
    $this->p5Teacher = chatTeacher('Kojo Addo', classOf: $this->p5);

    $this->mother = chatParent($this->ama);
    $this->otherParent = chatParent($this->kofi, '+233244000999', name: 'Adwoa Addo');
});

function chatApi(string $path): string
{
    return 'http://greenhill.localhost/api/v1/'.ltrim($path, '/');
}

/**
 * Signs in as the guardian with a real parent-app token (the parent middleware checks it).
 */
function actAsParent(Guardian $guardian): void
{
    test()->withToken(app(IssueParentToken::class)->handle(User::findOrFail($guardian->user_id), 'test'));
}

it("lists the child's teachers by name and role, never their phone or email", function () {
    actAsParent($this->mother);

    $response = $this->getJson(chatApi("children/{$this->ama->id}/teachers"))->assertOk();

    expect($response->json('data'))->toBe([
        ['id' => $this->classTeacher->id, 'name' => 'Yaw Mensah', 'role' => 'Class teacher', 'thread_id' => null],
        ['id' => $this->mathsTeacher->id, 'name' => 'Efua Darko', 'role' => 'Mathematics, Science', 'thread_id' => null],
    ]);
    expect($response->getContent())->not->toContain('+233200000001')->not->toContain('yaw@greenhill.test');
});

it("does not show another family's child's teachers", function () {
    actAsParent($this->mother);

    $this->getJson(chatApi("children/{$this->kofi->id}/teachers"))->assertNotFound();
});

it('opens a thread with a teacher, sends a message and lists it', function () {
    actAsParent($this->mother);

    $threadId = $this->postJson(chatApi("children/{$this->ama->id}/teachers/{$this->classTeacher->id}/thread"))
        ->assertSuccessful()->json('data.id');

    $this->postJson(chatApi("messages/{$threadId}"), ['body' => 'Ama will be absent tomorrow.'])
        ->assertCreated()->assertJsonPath('data.from_me', true);

    $this->getJson(chatApi('messages'))->assertOk()
        ->assertJsonPath('data.0.id', $threadId)
        ->assertJsonPath('data.0.teacher.name', 'Yaw Mensah')
        ->assertJsonPath('data.0.child.name', 'Ama')
        ->assertJsonPath('data.0.last_message.body', 'Ama will be absent tomorrow.')
        ->assertJsonPath('data.0.unread', 0)
        ->assertJsonPath('unread', 0)
        ->assertJsonPath('response_expectation', 'Teachers usually reply within 2 school days.');

    $this->getJson(chatApi("children/{$this->ama->id}/teachers"))->assertJsonPath('data.0.thread_id', $threadId);
});

it('refuses a teacher who does not teach the child', function () {
    actAsParent($this->mother);

    $this->postJson(chatApi("children/{$this->ama->id}/teachers/{$this->p5Teacher->id}/thread"))->assertForbidden();
});

it("shows the teacher's replies, marks them read and polls with after", function () {
    $thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
    $first = app(SendChatMessage::class)->handle($thread, userOf($this->mother), 'Hello');
    app(SendChatMessage::class)->handle($thread->fresh(), userOf($this->classTeacher), 'Hello, how can I help?');
    actAsParent($this->mother);

    expect($this->getJson(chatApi('messages'))->json('unread'))->toBe(1);

    $response = $this->getJson(chatApi("messages/{$thread->id}"))->assertOk()
        ->assertJsonPath('thread.open', true)
        ->assertJsonPath('unread', 0)
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.1.from_me', false);
    expect($response->json('seen_up_to'))->toBeGreaterThanOrEqual($first->id); // the teacher has seen it

    expect($this->getJson(chatApi('messages'))->json('unread'))->toBe(0);

    $last = $response->json('data.1.id');
    $this->getJson(chatApi("messages/{$thread->id}?after={$last}"))->assertJsonCount(0, 'data');
    app(SendChatMessage::class)->handle($thread->fresh(), userOf($this->classTeacher), 'Any news?');
    $this->getJson(chatApi("messages/{$thread->id}?after={$last}"))->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Any news?');
});

it("never shows another family's conversation", function () {
    $theirs = app(OpenChatThread::class)->handle($this->kofi, $this->otherParent, $this->p5Teacher);
    app(SendChatMessage::class)->handle($theirs, userOf($this->otherParent), 'Private');
    actAsParent($this->mother);

    $this->getJson(chatApi("messages/{$theirs->id}"))->assertNotFound();
    $this->postJson(chatApi("messages/{$theirs->id}"), ['body' => 'Hi'])->assertNotFound();
    expect($this->getJson(chatApi('messages'))->json('data'))->toBe([])
        ->and(ChatMessage::count())->toBe(1);
});

it('explains an empty message, and keeps a closed conversation readable', function () {
    $thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
    actAsParent($this->mother);

    $this->postJson(chatApi("messages/{$thread->id}"), ['body' => ' '])->assertUnprocessable()->assertJsonValidationErrors('body');

    // The teacher leaves: the conversation stays readable but takes no new messages.
    app(MarkStaffLeft::class)->handle($this->classTeacher, User::factory()->for($this->school)->create());
    $this->getJson(chatApi("messages/{$thread->id}"))->assertOk()->assertJsonPath('thread.open', false);
    $this->postJson(chatApi("messages/{$thread->id}"), ['body' => 'Hello'])->assertUnprocessable();
    expect(ChatThread::sole()->last_message_at)->toBeNull();
});

it("hides the conversations about a child once the guardian's access is removed", function () {
    $thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
    app(SendChatMessage::class)->handle($thread, userOf($this->mother), 'Hello');
    $this->mother->links()->sole()->update(['access_level' => GuardianAccess::None->value]);
    actAsParent($this->mother);

    $this->getJson(chatApi("messages/{$thread->id}"))->assertNotFound();
    expect($this->getJson(chatApi('messages'))->json('data'))->toBe([]);
});
