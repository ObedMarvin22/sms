<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Chat\OpenChatThread;
use App\Actions\Homework\HomeworkRules;
use App\Actions\Homework\SendHomeworkDigest;
use App\Actions\Homework\SetHomework;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\RoleKey;
use App\Livewire\Homework\Index;
use App\Models\Guardian;
use App\Models\Homework;
use App\Models\Programme;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Notifications\HomeworkSummary;
use App\Support\Chat\ChatContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 1: homework. Teachers set it by class and subject; parents see each child's
| homework with a "new" badge; a 17:00 push summary; it shows in the teacher's context panel.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool(); // Wednesday 28 Oct 2026, 09:00
    $this->onSchool($this->school);
    $this->term = Term::current()->sole();
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->maths = Subject::where('name', 'Mathematics')->sole();
    $this->science = Subject::where('name', 'Science')->sole();

    $this->mathsTeacher = chatTeacher('Efua Darko', teaches: $this->p4, subjects: ['Mathematics']);
    $this->classTeacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->other = chatTeacher('Kojo Addo', classOf: $this->p5);
    $this->mother = chatParent($this->ama);
});

function setHomework(User $by, Stream $stream, Subject $subject, array $data = [], ?UploadedFile $file = null): Homework
{
    return app(SetHomework::class)->handle($by, test()->term, $stream, $subject, ['title' => 'Fractions, page 24', 'details' => 'Questions 1 to 10.', 'due_on' => '2026-10-30', ...$data], $file);
}

function parentToken(Guardian $guardian): void
{
    test()->withToken(app(IssueParentToken::class)->handle(User::findOrFail($guardian->user_id), 'test'));
}

describe('setting homework', function () {
    it('lets the subject teacher set it, and the class teacher for any subject of their class', function () {
        $byTeacher = setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths);
        $byClassTeacher = setHomework(userOf($this->classTeacher), $this->p4, $this->science, ['title' => 'Plants worksheet']);

        expect($byTeacher->set_by)->toBe(userOf($this->mathsTeacher)->id)
            ->and($byTeacher->due_on?->toDateString())->toBe('2026-10-30')
            ->and($byClassTeacher->subject_id)->toBe($this->science->id);
    });

    it('refuses a teacher of another class', function () {
        setHomework(userOf($this->other), $this->p4, $this->maths);
    })->throws(AuthorizationException::class);

    it('needs a title and refuses a due date that has passed', function (array $data) {
        setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths, $data);
    })->with([[['title' => 'x']], [['due_on' => '2026-10-01']]])->throws(ValidationException::class);

    it('keeps a photo or PDF privately', function () {
        $homework = setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths, [], UploadedFile::fake()->image('page24.jpg'));

        expect($homework->attachmentKind())->toBe('image')
            ->and($homework->attachment_path)->toStartWith("homework/{$this->school->id}/{$this->p4->id}/");
        Storage::disk('local')->assertExists((string) $homework->attachment_path);
    });

    it('changes and removes homework, keeping the record', function () {
        $homework = setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths);
        app(SetHomework::class)->handle(userOf($this->mathsTeacher), $this->term, $this->p4, $this->maths, ['title' => 'Fractions, page 25'], homework: $homework);
        app(SetHomework::class)->remove(userOf($this->mathsTeacher), $homework->fresh());

        expect(Homework::count())->toBe(0)
            ->and(Homework::withTrashed()->sole()->title)->toBe('Fractions, page 25');
    });

    it('sets homework on the screen, for the classes the teacher may choose', function () {
        $this->actingAs(userOf($this->mathsTeacher));

        Livewire::test(Index::class)
            ->assertSet('pair', "{$this->p4->id}-{$this->maths->id}")
            ->assertDontSee('Primary 5')
            ->set('form.title', 'Times tables')
            ->set('form.due_on', '2026-10-29')
            ->set('file', UploadedFile::fake()->createWithContent('sheet.pdf', "%PDF-1.4\nx\n%%EOF"))
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Times tables');

        expect(Homework::sole()->attachment_name)->toBe('sheet.pdf');
    });
});

describe('parents', function () {
    it("shows a child's homework this term, newest first, marking new ones and then seeing them", function () {
        setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths, ['title' => 'First']);
        $this->travel(1)->hours();
        setHomework(userOf($this->classTeacher), $this->p4, $this->science, ['title' => 'Second']);
        setHomework(userOf($this->other), $this->p5, Subject::where('name', 'English Language')->sole(), ['title' => 'Not Ama\'s']);
        parentToken($this->mother);

        $this->getJson("http://greenhill.localhost/api/v1/children/{$this->ama->id}")->assertJsonPath('homework_new', 2);

        $this->getJson("http://greenhill.localhost/api/v1/children/{$this->ama->id}/homework")->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'Second')
            ->assertJsonPath('data.0.new', true)
            ->assertJsonPath('data.1.subject', 'Mathematics')
            ->assertJsonPath('data.1.teacher', 'Efua Darko');

        $this->getJson("http://greenhill.localhost/api/v1/children/{$this->ama->id}/homework")->assertJsonPath('data.0.new', false);
        $this->getJson("http://greenhill.localhost/api/v1/children/{$this->ama->id}")->assertJsonPath('homework_new', 0);
    });

    it("serves a homework file to the child's guardian only", function () {
        $homework = setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths, [], UploadedFile::fake()->image('page24.jpg'));
        $kofi = chatChild('Kofi', $this->p5);
        $otherParent = chatParent($kofi, '+233244000999', name: 'Adwoa Addo');

        parentToken($this->mother);
        $this->get("http://greenhill.localhost/api/v1/children/{$this->ama->id}/homework/{$homework->id}/file")->assertOk();

        $this->app['auth']->forgetGuards();
        parentToken($otherParent);
        $this->get("http://greenhill.localhost/api/v1/children/{$kofi->id}/homework/{$homework->id}/file")->assertNotFound();
    });

    it('leaves out SHS electives the student does not take', function () {
        $shs = chatStream('SHS 1');
        $kwame = chatChild('Kwame', $shs, Programme::where('name', 'Business')->sole()->id);
        $head = User::factory()->for($this->school)->withTwoFactor()->create();
        $head->assignRole(RoleKey::Headteacher->value);
        setHomework($head, $shs, Subject::where('name', 'Physics')->sole(), ['title' => 'Physics reading']);
        setHomework($head, $shs, Subject::where('name', 'English Language')->sole(), ['title' => 'Essay']);

        expect(HomeworkRules::forChild($kwame, $this->term)->pluck('title')->all())->toBe(['Essay']);
    });
});

describe('the 17:00 summary', function () {
    it("pushes today's homework to families with notices on, one push per family", function () {
        Notification::fake();
        $this->mother->updatePushSubscription('https://push.example.test/1', 'k', 'a', 'aes128gcm');
        chatParent(chatChild('Esi', $this->p4), '+233244000777', name: 'No Push Parent');
        setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths);
        setHomework(userOf($this->classTeacher), $this->p4, $this->science, ['title' => 'Plants']);

        expect(app(SendHomeworkDigest::class)->handle())->toBe(1);
        Notification::assertSentTo($this->mother, HomeworkSummary::class, fn (HomeworkSummary $n) => $n->lines[0]['text'] === 'Ama: Mathematics, Science');
    });

    it('sends nothing on a day with no new homework', function () {
        Notification::fake();
        $this->mother->updatePushSubscription('https://push.example.test/1', 'k', 'a', 'aes128gcm');
        setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths);
        $this->travel(1)->days();

        expect(app(SendHomeworkDigest::class)->handle())->toBe(0);
        Notification::assertNothingSent();
    });
});

it("shows the child's latest homework in the teacher's context panel", function () {
    setHomework(userOf($this->mathsTeacher), $this->p4, $this->maths);
    app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);

    expect(ChatContext::for($this->ama, $this->classTeacher)['homework'])->toBe([
        ['title' => 'Fractions, page 24', 'subject' => 'Mathematics', 'due' => 'Fri 30 Oct'],
    ]);
});
