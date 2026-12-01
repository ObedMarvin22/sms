<?php

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Attendance\NotifyAbsences;
use App\Actions\Attendance\ReportAbsence;
use App\Actions\ParentAuth\IssueParentToken;
use App\Enums\AttendanceStatus;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Livewire\Attendance\Register;
use App\Livewire\Attendance\Today;
use App\Models\AbsenceReport;
use App\Models\Guardian;
use App\Models\User;
use App\Notifications\StudentAbsent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Parent app 2, step 1: a parent tells the school a child will be away. The register shows the
| child as excused, no absence notice goes out, and the head sees it on Today's attendance.
*/

beforeEach(function () {
    $this->school = setUpChatSchool(); // Wednesday 28 Oct 2026, 09:00; registers lock at 10:00
    $this->onSchool($this->school);
    $this->p2 = chatStream('Primary 2');
    $this->teacher = classTeacherOf($this->p2);
    $this->kofi = chatChild('Kofi', $this->p2);
    $this->ama = chatChild('Ama', $this->p2);
    $this->mother = chatParent($this->kofi);
});

function reportAway(array $data = [], ?Guardian $by = null): AbsenceReport
{
    return app(ReportAbsence::class)->handle($by ?? test()->mother, [
        'student_id' => test()->kofi->id, 'starts_on' => '2026-10-28', 'reason' => 'sick', 'note' => 'Fever since last night', ...$data,
    ]);
}

describe('reporting', function () {
    it('records today or a few days ahead', function () {
        $today = reportAway();
        $later = reportAway(['starts_on' => '2026-11-02', 'ends_on' => '2026-11-04', 'reason' => 'appointment', 'note' => '']);

        expect($today->ends_on->toDateString())->toBe('2026-10-28')
            ->and($later->ends_on->toDateString())->toBe('2026-11-04')
            ->and($later->note)->toBeNull()
            ->and(ReportAbsence::span($later->starts_on, $later->ends_on))->toBe('Mon 2 Nov to Wed 4 Nov')
            ->and(Activity::where('log_name', 'attendance')->where('subject_type', $today->getMorphClass())->count())->toBe(2);
    });

    it('lets a guardian with limited access report too', function () {
        $father = chatParent($this->kofi, '+233244000222', GuardianAccess::Limited, 'Kwame Owusu');

        expect(reportAway(by: $father)->guardian_id)->toBe($father->id);
    });

    it('refuses a past day, today after the lock, too far ahead, too long, a weekend, an overlap and a bad reason', function (array $data, string $error, ?string $at = null) {
        if ($at !== null) {
            $this->travelTo($at);
        }
        if ($error === 'already told') {
            reportAway(['starts_on' => '2026-11-03']);
        }

        expect(fn () => reportAway($data))->toThrow(ValidationException::class, $error);
    })->with([
        'past day' => [['starts_on' => '2026-10-27'], 'already past'],
        'after lock' => [[], 'closed at 10:00', '2026-10-28 10:05:00'],
        'too far ahead' => [['starts_on' => '2026-12-10'], 'up to 30 days ahead'],
        'too long' => [['ends_on' => '2026-11-12'], 'up to 14 days'],
        'ends first' => [['starts_on' => '2026-11-03', 'ends_on' => '2026-11-02'], 'cannot be before'],
        'weekend' => [['starts_on' => '2026-10-31', 'ends_on' => '2026-11-01'], 'no school'],
        'overlap' => [['starts_on' => '2026-11-02', 'ends_on' => '2026-11-04'], 'already told'],
        'reason' => [['reason' => 'holiday'], 'Choose why'],
    ]);

    it('is only for the guardian\'s own children', function () {
        $stranger = chatParent($this->ama, '+233244000333', name: 'Esi Boateng');

        reportAway(by: $stranger);
    })->throws(ModelNotFoundException::class);

    it('can be cancelled before its first day, not after', function () {
        $later = reportAway(['starts_on' => '2026-11-02']);
        app(ReportAbsence::class)->cancel($this->mother, $later);
        expect($later->fresh()->cancelled_at)->not->toBeNull();

        // Cancelled, so the same days can be reported again.
        reportAway(['starts_on' => '2026-11-02']);

        expect(fn () => app(ReportAbsence::class)->cancel($this->mother, reportAway()))->toThrow(ValidationException::class, 'already started');
    });
});

describe('the register', function () {
    it('opens with the reported child excused and labelled, and keeps it when marking all present', function () {
        reportAway();

        Livewire::actingAs($this->teacher)->test(Register::class, ['streamId' => (string) $this->p2->id, 'date' => '2026-10-28'])
            ->assertSet("marks.{$this->kofi->id}.status", 'excused')
            ->assertSet("marks.{$this->kofi->id}.note", 'Reported by parent: Sick (Fever since last night)')
            ->assertSet("marks.{$this->ama->id}.status", 'present')
            ->assertSee('Sick, reported by Akosua Owusu')
            ->call('markAll', 'present')
            ->assertSet("marks.{$this->kofi->id}.status", 'excused');
    });

    it('turns an absent mark into excused when the parent reports after the register', function () {
        register($this->teacher, $this->p2, [$this->kofi->id => 'absent']);

        reportAway();

        expect(markOf($this->kofi))->toBe(AttendanceStatus::Excused)
            ->and(Activity::where('event', 'parent_reported')->count())->toBe(1);
    });

    it('sends no absence notice for a child the parent reported, even if marked absent', function () {
        Notification::fake();
        reportAway();
        $session = register($this->teacher, $this->p2, [$this->kofi->id => 'absent', $this->ama->id => 'absent']);
        chatParent($this->ama, '+233244000444', name: 'Yaa Mensah');

        app(NotifyAbsences::class)->handle($session);

        Notification::assertSentTimes(StudentAbsent::class, 1); // Ama's guardian only
    });
});

it('lists today\'s reports on Today\'s attendance', function () {
    reportAway();
    $head = User::factory()->for($this->school)->withTwoFactor()->create();
    $head->assignRole(RoleKey::Headteacher->value);

    Livewire::actingAs($head)->test(Today::class)
        ->assertSee('Reported away by parents')->assertSee('Kofi')->assertSee('Fever since last night')->assertSee('Told by Akosua Owusu');
});

describe('the parent app', function () {
    beforeEach(function () {
        $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($this->mother->user_id), 'test'));
    });

    it('reports, lists and cancels', function () {
        $this->postJson('http://greenhill.localhost/api/v1/absence-reports', [
            'student_id' => $this->kofi->id, 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-03', 'reason' => 'family',
        ])->assertCreated()->assertJsonPath('data.when', 'Mon 2 Nov to Tue 3 Nov');

        $list = $this->getJson('http://greenhill.localhost/api/v1/absence-reports')->assertOk()
            ->assertJsonPath('data.0.child.name', 'Kofi')->assertJsonPath('data.0.reason_label', 'Family matter')
            ->assertJsonPath('data.0.can_cancel', true)->assertJsonPath('earliest', '2026-10-28')
            ->assertJsonCount(4, 'reasons');

        $this->deleteJson('http://greenhill.localhost/api/v1/absence-reports/'.$list->json('data.0.id'))->assertOk();
        $this->getJson('http://greenhill.localhost/api/v1/absence-reports')->assertJsonPath('data.0.cancelled', true);
    });

    it('returns field errors, and offers tomorrow once the register has locked', function () {
        $this->postJson('http://greenhill.localhost/api/v1/absence-reports', ['student_id' => $this->kofi->id, 'starts_on' => '2026-10-27', 'reason' => 'sick'])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');

        $this->travelTo('2026-10-28 11:00:00');
        $this->getJson('http://greenhill.localhost/api/v1/absence-reports')->assertJsonPath('earliest', '2026-10-29');
    });
});
