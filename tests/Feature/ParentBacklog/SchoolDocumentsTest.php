<?php

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\Announcements\PublishDocument;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\RoleKey;
use App\Livewire\Announcements\Documents;
use App\Models\SchoolDocument;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 8: school documents for parents (booklists, rules, uniform lists), for the whole
| school or chosen classes.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpPickupSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->p5 = chatStream('Primary 5');
    $this->ama = chatChild('Ama', $this->p4);
    $this->mother = chatParent($this->ama);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
});

function docPdf(string $name = 'booklist.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nbooks\n%%EOF");
}

function publishDoc(User $by, array $data = []): SchoolDocument
{
    return app(PublishDocument::class)->handle($by, ['title' => 'School rules', ...$data], docPdf());
}

it('shows parents whole-school documents and those for their children\'s classes only', function () {
    publishDoc($this->head);
    publishDoc($this->head, ['title' => 'Primary 4 booklist', 'class_ids' => [$this->p4->school_class_id]]);
    publishDoc($this->head, ['title' => 'Primary 5 booklist', 'class_ids' => [$this->p5->school_class_id]]);
    $withdrawn = publishDoc($this->head, ['title' => 'Old uniform list']);
    app(PublishDocument::class)->withdraw($this->head, $withdrawn);

    expect(PublishDocument::forGuardian($this->mother)->pluck('title')->all())->toBe(['Primary 4 booklist', 'School rules']);
});

it('is for heads and administrators, and needs a title and a file', function () {
    $teacher = userOf(chatTeacher('Yaw Mensah', classOf: $this->p4));

    expect(fn () => publishDoc($teacher))->toThrow(AuthorizationException::class)
        ->and(fn () => app(PublishDocument::class)->handle($this->head, ['title' => 'Rules'], null))->toThrow(ValidationException::class, 'Choose the PDF')
        ->and(fn () => publishDoc($this->head, ['title' => 'x']))->toThrow(ValidationException::class);
});

it('lists and serves documents in the parent app, and no others', function () {
    $mine = publishDoc($this->head, ['title' => 'Primary 4 booklist', 'class_ids' => [$this->p4->school_class_id]]);
    $theirs = publishDoc($this->head, ['title' => 'Primary 5 booklist', 'class_ids' => [$this->p5->school_class_id]]);
    $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

    $this->getJson('http://greenhill.localhost/api/v1/documents')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.for', 'Primary 4')->assertJsonPath('data.0.kind', 'pdf');
    $this->get("http://greenhill.localhost/api/v1/documents/{$mine->id}/file")->assertOk()->assertDownload('booklist.pdf');
    $this->get("http://greenhill.localhost/api/v1/documents/{$theirs->id}/file")->assertNotFound();
});

it('publishes and withdraws on the staff screen', function () {
    $this->actingAs($this->head);

    Livewire::test(Documents::class)
        ->call('startCreate')
        ->set('form.title', 'Uniform list')
        ->set('file', docPdf('uniform.pdf'))
        ->call('publish')
        ->assertHasNoErrors()
        ->assertSee('Uniform list')
        ->call('withdraw', SchoolDocument::sole()->id)
        ->assertSee('Withdrawn');
});
