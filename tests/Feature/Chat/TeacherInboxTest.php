<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Chat\ListChatThreads;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Enums\ChatSide;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Livewire\Chat\Inbox;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use Livewire\Livewire;

/*
| Sprint 7 step 2: the teacher's inbox. Their own conversations only, unread counts, replying,
| read marks, starting a conversation with a pupil's parent.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school); // route() inside Livewire views needs the school
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->esi = chatChild('Esi', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);

    $this->teacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->other = chatTeacher('Kojo Addo', classOf: $this->p5);
    $this->mother = chatParent($this->ama);
    $this->father = chatParent($this->esi, '+233244000222', name: 'Kwesi Boateng');
    $this->kofiMum = chatParent($this->kofi, '+233244000333', name: 'Adwoa Addo');
});

function inboxThread(Student $child, Guardian $guardian, Staff $staff, array $fromParent = ['Hello']): ChatThread
{
    $thread = app(OpenChatThread::class)->handle($child, $guardian, $staff);
    foreach ($fromParent as $body) {
        app(SendChatMessage::class)->handle($thread, userOf($guardian), $body);
    }

    return $thread->fresh();
}

describe('the list', function () {
    it('lists only this teacher\'s conversations, newest first, with unread counts and the last message', function () {
        $older = inboxThread($this->ama, $this->mother, $this->teacher, ['Hi', 'Question about homework']);
        $this->travel(5)->minutes();
        $newer = inboxThread($this->esi, $this->father, $this->teacher, ['Esi is unwell']);
        inboxThread($this->kofi, $this->kofiMum, $this->other);

        $threads = app(ListChatThreads::class)->handle(ChatSide::Staff, $this->teacher->id);

        expect($threads->pluck('id')->all())->toBe([$newer->id, $older->id])
            ->and($threads->pluck('unread_count')->all())->toBe([1, 2])
            ->and($threads->last()->last_body)->toBe('Question about homework');
    });

    it('leaves out threads with no messages and finds by child or parent name', function () {
        app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->teacher); // empty
        inboxThread($this->esi, $this->father, $this->teacher);

        $list = fn (string $q = '') => app(ListChatThreads::class)->handle(ChatSide::Staff, $this->teacher->id, $q)->pluck('student_id')->all();

        expect($list())->toBe([$this->esi->id])
            ->and($list('kwesi'))->toBe([$this->esi->id])
            ->and($list('Esi'))->toBe([$this->esi->id])
            ->and($list('100%'))->toBe([]);
    });

    it('totals unread messages for a badge', function () {
        inboxThread($this->ama, $this->mother, $this->teacher, ['a', 'b']);
        inboxThread($this->esi, $this->father, $this->teacher, ['c']);

        expect(ListChatThreads::unreadTotal(ChatSide::Staff, $this->teacher->id))->toBe(3)
            ->and(ListChatThreads::unreadTotal(ChatSide::Guardian, $this->mother->id))->toBe(0);
    });
});

describe('the screen', function () {
    it('shows the conversations and opens one, marking it read', function () {
        $thread = inboxThread($this->ama, $this->mother, $this->teacher, ['Ama will be late today.']);

        $this->actingAs(userOf($this->teacher));
        Livewire::test(Inbox::class)
            ->assertSee('Akosua Owusu')
            ->assertSee('Ama will be late today.')
            ->call('select', $thread->id)
            ->assertSet('threadId', $thread->id)
            ->assertSee('mother of Ama Owusu');

        expect($thread->fresh()->unreadCountFor(ChatSide::Staff))->toBe(0);
    });

    it('sends a reply and shows Seen once the parent has read it', function () {
        $thread = inboxThread($this->ama, $this->mother, $this->teacher);
        $this->actingAs(userOf($this->teacher));

        $page = Livewire::withQueryParams(['thread' => $thread->id])->test(Inbox::class)
            ->set('body', 'Thanks for letting me know.')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('body', '')
            ->assertSee('Thanks for letting me know.')
            ->assertDontSeeHtml('data-test="seen"');

        $thread->fresh()->forceFill(['guardian_read_id' => ChatMessage::max('id')])->save();
        $page->call('refresh')->assertSeeHtml('data-test="seen"');
    });

    it('shows a validation message for an empty reply', function () {
        $thread = inboxThread($this->ama, $this->mother, $this->teacher);
        $this->actingAs(userOf($this->teacher));

        Livewire::withQueryParams(['thread' => $thread->id])->test(Inbox::class)
            ->set('body', '   ')->call('send')->assertHasErrors('body');
    });

    it("never opens another teacher's conversation", function () {
        $theirs = inboxThread($this->kofi, $this->kofiMum, $this->other, ['Private']);
        $this->actingAs(userOf($this->teacher));

        Livewire::withQueryParams(['thread' => $theirs->id])->test(Inbox::class)
            ->assertSet('threadId', null)
            ->call('select', $theirs->id)
            ->assertSet('threadId', null)
            ->assertDontSee('Kofi has a fever');
    });

    it('starts a conversation with the parent of a pupil the teacher teaches', function () {
        chatParent($this->ama, '+233244000444', GuardianAccess::None, 'Contact Only');
        $this->actingAs(userOf($this->teacher));

        $page = Livewire::test(Inbox::class)
            ->call('startNew')
            ->set('childSearch', 'ama')
            ->assertSee('Ama Owusu')
            ->assertDontSee('Esi Owusu')
            ->assertDontSee('Contact Only')   // contact only: not offered
            ->assertDontSee('Kofi Owusu');    // not this teacher's pupil

        $page->call('openWith', $this->ama->id, $this->mother->id);

        $thread = ChatThread::sole();
        expect($thread->staff_id)->toBe($this->teacher->id)
            ->and($page->get('threadId'))->toBe($thread->id);
    });

    it('refuses to start one with a child the teacher does not teach', function () {
        $this->actingAs(userOf($this->teacher));

        Livewire::test(Inbox::class)->call('openWith', $this->kofi->id, $this->kofiMum->id);

        expect(ChatThread::count())->toBe(0);
    });

    it('explains itself to staff with no teaching record, and is forbidden without the permission', function () {
        $head = User::factory()->for($this->school)->withTwoFactor()->create();
        $head->assignRole(RoleKey::Headteacher->value);
        $this->actingAs($head);
        Livewire::test(Inbox::class)->assertSee('not linked to an active staff record');

        $bursar = User::factory()->for($this->school)->withTwoFactor()->create();
        $bursar->assignRole(RoleKey::Bursar->value);
        $this->actingAs($bursar);
        Livewire::test(Inbox::class)->assertForbidden();
    });

    it('is on the staff menu and the messages page loads', function () {
        $this->actingAs(userOf($this->teacher));

        $this->get('http://greenhill.localhost/messages')->assertOk()->assertSee('Messages');
    });
});
