<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\ParentAuth\IssueParentToken;
use App\Livewire\Chat\Inbox;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 7 step 4: attachments. Photos and PDFs up to 5 MB, the type read from the contents,
| stored privately per school, and served only to the two sides of the thread.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool();
    $this->onSchool($this->school); // route() inside Livewire views needs the school
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->kofi = chatChild('Kofi', $this->p5);
    $this->teacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->otherTeacher = chatTeacher('Kojo Addo', classOf: $this->p5);
    $this->mother = chatParent($this->ama);
    $this->otherParent = chatParent($this->kofi, '+233244000999', name: 'Adwoa Addo');
    $this->thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->teacher);
});

function chatPdf(string $name = 'Clinic note.pdf', int $padKb = 1): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".str_repeat('x', $padKb * 1024)."\n%%EOF");
}

function withParentToken(Guardian $guardian): void
{
    test()->withToken(app(IssueParentToken::class)->handle(User::findOrFail($guardian->user_id), 'test'));
}

describe('sending', function () {
    it('stores a PDF privately under the school and thread, with a clean name', function () {
        $message = app(SendChatMessage::class)->handle($this->thread, userOf($this->mother), 'The clinic note.', chatPdf('../../Clinic note<>.pdf'));

        expect($message->attachment_mime)->toBe('application/pdf')
            ->and($message->attachment_name)->toBe('Clinic note.pdf')
            ->and($message->attachment_path)->toStartWith("chat/{$this->school->id}/{$this->thread->id}/")
            ->and($message->attachment_path)->toEndWith('.pdf');
        Storage::disk('local')->assertExists((string) $message->attachment_path);
    });

    it('accepts a photo with no text', function () {
        $message = app(SendChatMessage::class)->handle($this->thread, userOf($this->mother), '', UploadedFile::fake()->image('rash.png', 400, 300));

        expect($message->body)->toBe('')->and($message->attachment_mime)->toBe('image/png');
    });

    it('refuses videos, other files, a renamed file, and anything over 5 MB', function (Closure $file, string $error) {
        expect(fn () => app(SendChatMessage::class)->handle($this->thread, userOf($this->mother), 'See this', $file()))
            ->toThrow(ValidationException::class, $error);
        expect(ChatMessage::count())->toBe(0);
    })->with([
        'video' => [fn () => UploadedFile::fake()->createWithContent('clip.mp4', "\x00\x00\x00\x18ftypmp42".str_repeat("\x00", 64)), 'Videos and other files cannot be sent'],
        'a text file named .pdf' => [fn () => UploadedFile::fake()->createWithContent('fake.pdf', 'just some text'), 'Videos and other files cannot be sent'],
        'too large' => [fn () => chatPdf('big.pdf', 5 * 1024 + 1), 'larger than 5 MB'],
    ]);

    it('still needs text or a file', function () {
        app(SendChatMessage::class)->handle($this->thread, userOf($this->mother), '  ');
    })->throws(ValidationException::class, 'Write a message first');
});

describe('viewing', function () {
    beforeEach(function () {
        $this->message = app(SendChatMessage::class)->handle($this->thread, userOf($this->mother), '', chatPdf());
    });

    it('lets the teacher of the thread open it, and no other teacher', function () {
        $url = "http://greenhill.localhost/messages/attachments/{$this->message->id}";

        $this->actingAs(userOf($this->teacher))->get($url)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('Clinic note.pdf');

        $this->actingAs(userOf($this->otherTeacher))->get($url)->assertNotFound();
    });

    it('lets the parent of the thread open it through the API, and no other parent', function () {
        $url = "http://greenhill.localhost/api/v1/messages/{$this->thread->id}/attachments/{$this->message->id}";

        withParentToken($this->mother);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->app['auth']->forgetGuards();
        withParentToken($this->otherParent);
        $this->get($url)->assertNotFound();
    });

    it('describes the attachment in the parent API', function () {
        withParentToken($this->mother);

        $this->getJson("http://greenhill.localhost/api/v1/messages/{$this->thread->id}")
            ->assertJsonPath('data.0.attachment.name', 'Clinic note.pdf')
            ->assertJsonPath('data.0.attachment.kind', 'pdf')
            ->assertJsonPath('data.0.attachment.size', $this->message->attachment_size)
            ->assertJsonMissingPath('data.0.attachment.path');
    });
});

describe('the apps', function () {
    it('lets the parent send a photo from the app', function () {
        withParentToken($this->mother);

        $this->post("http://greenhill.localhost/api/v1/messages/{$this->thread->id}", ['body' => '', 'file' => UploadedFile::fake()->image('homework.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.attachment.kind', 'image');
    });

    it('lets the teacher attach a file in the inbox', function () {
        $this->actingAs(userOf($this->teacher));

        Livewire::withQueryParams(['thread' => $this->thread->id])->test(Inbox::class)
            ->set('file', chatPdf('Term letter.pdf'))
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('file', null)
            ->assertSee('Term letter.pdf');

        expect(ChatThread::sole()->last_message_at)->not->toBeNull();
    });

    it("shows the inbox an attachment's error", function () {
        $this->actingAs(userOf($this->teacher));

        Livewire::withQueryParams(['thread' => $this->thread->id])->test(Inbox::class)
            ->set('file', UploadedFile::fake()->createWithContent('notes.txt', 'plain text'))
            ->call('send')
            ->assertHasErrors('file');
    });
});
