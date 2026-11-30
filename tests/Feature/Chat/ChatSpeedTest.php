<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Chat\ListChatThreads;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\ChatSide;
use App\Livewire\Chat\Inbox;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
| Sprint 7 step 8: polling must stay cheap. The inbox refreshes every 12–30 s and the parent app
| every 12–30 s, so listing conversations and fetching new messages take the same number of
| queries for a teacher with 3 conversations as for one with 30.
*/

function chatQueries(Closure $work): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $work();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

/**
 * $count families in the stream, each with a conversation of two messages with the teacher.
 *
 * @return list<ChatThread>
 */
function chatFamilies(Stream $stream, Staff $teacher, int $count, string $prefix): array
{
    $threads = [];
    foreach (range(1, $count) as $i) {
        $child = chatChild("{$prefix}{$i}", $stream);
        $guardian = chatParent($child, sprintf('+2332440%02d%03d', crc32($prefix) % 100, $i), name: "Parent {$prefix}{$i}");
        $thread = app(OpenChatThread::class)->handle($child, $guardian, $teacher);
        app(SendChatMessage::class)->handle($thread, userOf($guardian), 'Hello');
        app(SendChatMessage::class)->handle($thread->fresh(), userOf($teacher), 'Hello, noted.');
        $threads[] = $thread;
    }

    return $threads;
}

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->small = chatTeacher('Yaw Mensah', classOf: chatStream('Primary 4'));
    $this->large = chatTeacher('Kojo Addo', classOf: chatStream('Primary 5'));
    $this->smallThreads = chatFamilies(chatStream('Primary 4'), $this->small, 3, 'S');
    $this->largeThreads = chatFamilies(chatStream('Primary 5'), $this->large, 30, 'L');
});

it('lists a teacher\'s conversations in the same number of queries for 3 or 30', function () {
    $count = fn (Staff $staff) => chatQueries(fn () => app(ListChatThreads::class)->handle(ChatSide::Staff, $staff->id)->each(fn (ChatThread $t) => [$t->student->currentEnrolment?->stream->full_name, $t->guardian->name]));

    expect($count($this->large))->toBe($count($this->small));
});

it('refreshes the inbox in the same number of queries for 3 or 30 conversations', function () {
    $refresh = function (Staff $staff, ChatThread $open): int {
        $this->actingAs(User::findOrFail($staff->user_id));
        $page = Livewire::withQueryParams(['thread' => $open->id])->test(Inbox::class);

        return chatQueries(fn () => $page->call('refresh'));
    };

    expect($refresh($this->large, $this->largeThreads[0]))->toBe($refresh($this->small, $this->smallThreads[0]));
});

it("serves the parent app's polls in a fixed number of queries", function () {
    $poll = function (ChatThread $thread): int {
        $guardian = Guardian::findOrFail($thread->guardian_id);
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($guardian->user_id), 'test'));

        return chatQueries(function () use ($thread) {
            $this->getJson('http://greenhill.localhost/api/v1/messages')->assertOk();
            $this->getJson("http://greenhill.localhost/api/v1/messages/{$thread->id}?after=1")->assertOk();
        });
    };

    $first = $poll($this->smallThreads[0]);
    $this->app['auth']->forgetGuards();

    expect($poll($this->largeThreads[29]))->toBe($first);
});
