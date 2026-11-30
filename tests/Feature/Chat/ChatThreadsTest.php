<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Chat\ChatRules;
use App\Actions\Chat\MarkChatThreadRead;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\Staff\AssignTeacher;
use App\Actions\Staff\MarkStaffLeft;
use App\Enums\ChatSide;
use App\Enums\GuardianAccess;
use App\Enums\PermissionKey;
use App\Enums\RoleKey;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\GuardianStudent;
use App\Models\Programme;
use App\Models\School;
use App\Models\Subject;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
| Sprint 7 step 1: chat threads and messages. One thread per child, guardian and teacher; the
| child's class teacher and subject teachers this year; messages never edited or deleted.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');

    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);

    $this->classTeacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->mathsTeacher = chatTeacher('Efua Darko', teaches: $this->p4, subjects: ['Mathematics']);
    $this->p5Teacher = chatTeacher('Kojo Addo', classOf: $this->p5);

    $this->mother = chatParent($this->ama);
});

function chatSend(ChatThread $thread, User $by, string $body = 'Good morning.'): ChatMessage
{
    return app(SendChatMessage::class)->handle($thread, $by, $body);
}

describe('who may chat', function () {
    it("lists the child's class teacher first, then subject teachers with their subjects", function () {
        $contacts = ChatRules::teachersFor($this->ama);

        expect(array_keys($contacts))->toBe([$this->classTeacher->id, $this->mathsTeacher->id])
            ->and($contacts[$this->classTeacher->id]['class_teacher'])->toBeTrue()
            ->and($contacts[$this->mathsTeacher->id]['subjects'])->toBe(['Mathematics']);
    });

    it('merges a class teacher who also teaches a subject', function () {
        app(AssignTeacher::class)->handle($this->p4, Subject::where('name', 'English Language')->sole(), $this->classTeacher);

        $contacts = ChatRules::teachersFor($this->ama);

        expect($contacts)->toHaveCount(2)
            ->and($contacts[$this->classTeacher->id])->toMatchArray(['class_teacher' => true, 'subjects' => ['English Language']]);
    });

    it('lets a parent and a teacher of the child open one thread, from either side', function () {
        $fromParent = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
        $fromTeacher = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);

        expect($fromTeacher->is($fromParent))->toBeTrue()
            ->and(ChatThread::count())->toBe(1);
    });

    it('refuses a teacher who does not teach the child', function () {
        app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->p5Teacher);
    })->throws(AuthorizationException::class, 'does not teach this child');

    it('refuses a guardian who is contact only, or not linked at all', function () {
        $contactOnly = chatParent($this->kofi, '+233244000222', GuardianAccess::None);
        expect(fn () => app(OpenChatThread::class)->handle($this->kofi, $contactOnly, $this->p5Teacher))
            ->toThrow(AuthorizationException::class)
            ->and(fn () => app(OpenChatThread::class)->handle($this->kofi, $this->mother, $this->p5Teacher))
            ->toThrow(AuthorizationException::class);
    });

    it('lets a guardian with limited access chat', function () {
        $father = chatParent($this->ama, '+233244000333', GuardianAccess::Limited, 'Kwame Owusu');

        expect(app(OpenChatThread::class)->handle($this->ama, $father, $this->mathsTeacher))->toBeInstanceOf(ChatThread::class);
    });

    it('leaves out teachers who have left, have no login, or may not message parents', function () {
        $noLogin = chatTeacher('Ama Badu', teaches: $this->p4, subjects: ['Science']);
        $noLogin->forceFill(['user_id' => null])->save();

        $role = Role::findByName(RoleKey::SubjectTeacher->value);
        $role->revokePermissionTo(PermissionKey::MessagesParents->value);
        app()->make(PermissionRegistrar::class)->forgetCachedPermissions();

        expect(array_keys(ChatRules::teachersFor($this->ama)))->toBe([$this->classTeacher->id]);

        app(MarkStaffLeft::class)->handle($this->classTeacher, User::factory()->for($this->school)->create());
        expect(ChatRules::teachersFor($this->ama))->toBe([]);
    });

    it('offers SHS elective teachers only to students of those programmes', function () {
        $shs = chatStream('SHS 1');
        $kwame = chatChild('Kwame', $shs, Programme::where('name', 'General Science')->sole()->id);
        $efua = chatChild('Efua', $shs, Programme::where('name', 'Business')->sole()->id);
        $physics = chatTeacher('Nana Asante', teaches: $shs, subjects: ['Physics']);
        $english = chatTeacher('Abena Kyei', teaches: $shs, subjects: ['English Language']);

        expect(array_keys(ChatRules::teachersFor($kwame)))->toEqualCanonicalizing([$physics->id, $english->id])
            ->and(array_keys(ChatRules::teachersFor($efua)))->toBe([$english->id]);
    });
});

describe('messages', function () {
    beforeEach(function () {
        $this->thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
        $this->parentUser = userOf($this->mother);
        $this->teacherUser = userOf($this->classTeacher);
    });

    it('sends as the right side and moves the thread up', function () {
        $message = chatSend($this->thread, $this->parentUser, "  Ama has a cough today.\r\nShe will be late.  ");

        expect($message->sender)->toBe(ChatSide::Guardian)
            ->and($message->sent_by)->toBe($this->parentUser->id)
            ->and($message->body)->toBe("Ama has a cough today.\nShe will be late.")
            ->and($this->thread->fresh()->last_message_at?->toDateTimeString())->toBe('2026-10-28 09:00:00');

        expect(chatSend($this->thread, $this->teacherUser, 'Thank you, noted.')->sender)->toBe(ChatSide::Staff);
    });

    it('refuses anyone outside the thread', function () {
        chatSend($this->thread, userOf($this->mathsTeacher));
    })->throws(AuthorizationException::class);

    it('refuses an empty or too long message', function (string $body) {
        chatSend($this->thread, $this->parentUser, $body);
    })->with(['   ', str_repeat('a', ChatMessage::MAX_LENGTH + 1)])->throws(ValidationException::class);

    it("closes the thread, but keeps it readable, when the guardian's access goes", function () {
        chatSend($this->thread, $this->parentUser);
        GuardianStudent::where('guardian_id', $this->mother->id)->sole()->update(['access_level' => GuardianAccess::None->value]);

        expect(ChatRules::isOpen($this->thread->fresh()))->toBeFalse()
            ->and(fn () => chatSend($this->thread->fresh(), $this->teacherUser))->toThrow(ValidationException::class, 'closed')
            ->and($this->thread->messages()->count())->toBe(1);
    });

    it('never edits or deletes a message or a thread', function () {
        $message = chatSend($this->thread, $this->parentUser);

        expect(fn () => $message->update(['body' => 'changed']))->toThrow(LogicException::class)
            ->and(fn () => $message->delete())->toThrow(LogicException::class)
            ->and(fn () => $this->thread->delete())->toThrow(LogicException::class)
            ->and(ChatMessage::sole()->body)->toBe('Good morning.');
    });
});

describe('read marks', function () {
    beforeEach(function () {
        $this->thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
        $this->parentUser = userOf($this->mother);
        $this->teacherUser = userOf($this->classTeacher);
    });

    it('counts unread messages from the other side and shows Seen once read', function () {
        $first = chatSend($this->thread, $this->parentUser, 'Hello');
        chatSend($this->thread, $this->parentUser, 'Are you there?');
        $thread = $this->thread->fresh();

        expect($thread->unreadCountFor(ChatSide::Staff))->toBe(2)
            ->and($thread->unreadCountFor(ChatSide::Guardian))->toBe(0) // your own messages are read
            ->and($first->isSeenIn($thread))->toBeFalse();

        $thread = app(MarkChatThreadRead::class)->handle($thread, $this->teacherUser)->fresh();

        expect($thread->unreadCountFor(ChatSide::Staff))->toBe(0)
            ->and($first->isSeenIn($thread))->toBeTrue();
    });

    it('never moves a read mark backwards', function () {
        chatSend($this->thread, $this->parentUser);
        $thread = app(MarkChatThreadRead::class)->handle($this->thread->fresh(), $this->teacherUser);
        $mark = $thread->staff_read_id;

        $thread->forceFill(['staff_read_id' => $mark + 5])->save();
        app(MarkChatThreadRead::class)->handle($thread->fresh(), $this->teacherUser);

        expect($thread->fresh()->staff_read_id)->toBe($mark + 5);
    });
});

it("keeps one school's threads from another", function () {
    app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);
    $hillview = School::factory()->active()->create(['subdomain' => 'hillview']);

    app(CurrentSchool::class)->runFor($hillview, fn () => expect(ChatThread::count())->toBe(0));
    expect(ChatThread::count())->toBe(1);
});
