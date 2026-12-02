<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\SaveStaffFile;
use App\Actions\Hr\SendHrReminders;
use App\Actions\Hr\StaffDocuments;
use App\Actions\Staff\MarkStaffLeft;
use App\Enums\RoleKey;
use App\Livewire\Staff\File;
use App\Models\StaffDocument;
use App\Models\User;
use App\Notifications\HrExpiring;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 14 (HR) step 2: documents in a staff file, and reminders of staff dates coming up. Now
| is Wednesday 28 Oct 2026.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->hr = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->hr->assignRole(RoleKey::Administrator->value);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
});

function staffPdf(string $name = 'licence.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nlicence\n%%EOF");
}

function addDocument(array $data = [], $staff = null, ?UploadedFile $file = null): StaffDocument
{
    return app(StaffDocuments::class)->add(test()->hr, $staff ?? test()->mrsAsante, ['kind' => 'licence', 'label' => 'NTC licence', 'expires_on' => '2026-11-10', ...$data], $file ?? staffPdf());
}

describe('documents', function () {
    it('adds a PDF to the private disk, logged, and opens it for HR staff and the person only', function () {
        $doc = addDocument();

        Storage::disk('local')->assertExists($doc->path);
        expect($doc->path)->toStartWith("staff/{$this->school->id}/{$this->mrsAsante->id}/")
            ->and($doc->original_name)->toBe('licence.pdf')
            ->and(Activity::where('event', 'document_added')->sole()->properties['label'])->toBe('NTC licence');

        $url = "http://greenhill.localhost/staff/{$this->mrsAsante->id}/documents/{$doc->id}";
        $this->actingAs($this->hr)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(userOf($this->mrsAsante))->get($url)->assertOk();
        $this->actingAs($this->head)->get($url)->assertForbidden();
        $this->actingAs(userOf($this->mrAddo))->get($url)->assertForbidden();
        $this->actingAs($this->hr)->get("http://greenhill.localhost/staff/{$this->mrAddo->id}/documents/{$doc->id}")->assertNotFound();
    });

    it('refuses other files, a missing file, and staff who do not manage HR', function () {
        expect(fn () => addDocument(file: UploadedFile::fake()->createWithContent('notes.docx', 'PK'.str_repeat("\x00", 40))))->toThrow(ValidationException::class, 'or a PDF')
            ->and(fn () => app(StaffDocuments::class)->add($this->hr, $this->mrsAsante, ['kind' => 'contract'], null))->toThrow(ValidationException::class, 'Choose the PDF')
            ->and(fn () => app(StaffDocuments::class)->add($this->head, $this->mrsAsante, ['kind' => 'contract'], staffPdf()))->toThrow(AuthorizationException::class);
    });

    it('removes a document and its file, logged', function () {
        $doc = addDocument();
        app(StaffDocuments::class)->remove($this->hr, $doc);

        Storage::disk('local')->assertMissing($doc->path);
        expect(StaffDocument::count())->toBe(0)->and(Activity::where('event', 'document_removed')->count())->toBe(1);
    });

    it('lists documents on the file with their expiry, and adds one there', function () {
        addDocument();

        Livewire::actingAs($this->hr)->test(File::class, ['staff' => $this->mrsAsante->id])
            ->assertSee('NTC licence')->assertSee('Expires 10 Nov 2026')
            ->call('startDocument')->set('docKind', 'certificate')->set('docLabel', 'B.Ed. certificate')->set('upload', staffPdf('bed.pdf'))
            ->call('addDocument')->assertHasNoErrors()->assertSee('B.Ed. certificate');

        Livewire::actingAs($this->head)->test(File::class, ['staff' => $this->mrsAsante->id])->assertDontSee('NTC licence');
    });
});

describe('staff dates coming up', function () {
    beforeEach(function () {
        Notification::fake();
        app(SaveStaffFile::class)->handle($this->hr, $this->mrsAsante, 'employment', [
            'kind' => 'contract', 'employed_on' => '2025-09-01', 'probation_ends_on' => '2026-12-15', 'contract_ends_on' => '2026-11-20',
        ]);
        addDocument(); // the licence expires 10 Nov
    });

    it('emails HR staff once about contracts, probations and documents in the next 30 days', function () {
        expect(app(SendHrReminders::class)->handle())->toBe(2); // probation is 48 days away

        Notification::assertSentTo($this->hr, HrExpiring::class, fn (HrExpiring $n) => array_map(fn ($i) => "{$i['name']}: {$i['what']} on {$i['on']}", $n->items) === [
            'Abena Asante: ntc licence expires on Tue 10 Nov 2026',
            'Abena Asante: contract ends on Fri 20 Nov 2026',
        ]);
        Notification::assertNotSentTo([$this->head, userOf($this->mrsAsante)], HrExpiring::class);
        expect(app(SendHrReminders::class)->handle())->toBe(0);
    });

    it('reminds again for a new date, catches up a missed week, and forgets staff who left', function () {
        app(SendHrReminders::class)->handle();
        $this->travelTo('2026-11-20 08:00:00'); // probation (15 Dec) now within 30 days
        expect(app(SendHrReminders::class)->handle())->toBe(1);

        app(SaveStaffFile::class)->handle($this->hr, $this->mrsAsante, 'employment', [
            'kind' => 'contract', 'employed_on' => '2025-09-01', 'probation_ends_on' => '2026-12-15', 'contract_ends_on' => '2026-12-18',
        ]);
        expect(app(SendHrReminders::class)->handle())->toBe(1); // the renewed contract date

        app(MarkStaffLeft::class)->handle($this->mrsAsante->fresh(), $this->hr);
        addDocument(['expires_on' => '2026-12-01', 'label' => 'First aid certificate']);
        expect(app(SendHrReminders::class)->handle())->toBe(0);
    });

    it('runs for every school from the scheduler', function () {
        $this->artisan('hr:reminders')->expectsOutputToContain('Reminded HR staff of 2 staff dates.')->assertSuccessful();
    });
});
