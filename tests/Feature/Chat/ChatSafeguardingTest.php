<?php

require_once __DIR__.'/helpers.php';
require_once __DIR__.'/../Attendance/helpers.php';

use App\Actions\Assessment\CreateAssessmentTask;
use App\Actions\Assessment\SaveScore;
use App\Actions\Assessment\SetUpDefaultSchemes;
use App\Actions\Assessment\TaskRules;
use App\Actions\Chat\ChatRules;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\ReportChatThread;
use App\Actions\Chat\ReviewChatThread;
use App\Actions\Chat\SaveChatSettings;
use App\Actions\Chat\SendChatMessage;
use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Staff\MarkStaffLeft;
use App\Enums\ChatSide;
use App\Enums\RoleKey;
use App\Livewire\Chat\Inbox;
use App\Livewire\Chat\Review;
use App\Livewire\Chat\Settings;
use App\Models\AcademicYear;
use App\Models\Activity;
use App\Models\ChatReport;
use App\Models\ChatThread;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Support\Chat\ChatContext;
use App\Support\Chat\ChatSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 7 step 7: safeguarding and context. Reports from both sides; heads review only reported
| threads or after a logged complaint; school chat settings; threads move to the class teacher
| when a teacher leaves; the teacher's context panel.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->p4 = chatStream('Primary 4');
    $this->ama = chatChild('Ama', $this->p4);
    $this->classTeacher = chatTeacher('Yaw Mensah', classOf: $this->p4);
    $this->maths = chatTeacher('Efua Darko', teaches: $this->p4, subjects: ['Mathematics']);
    $this->mother = chatParent($this->ama);
    $this->thread = app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->maths);
    app(SendChatMessage::class)->handle($this->thread, userOf($this->mother), 'Why was Ama punished?');

    $this->head = User::factory()->for($this->school)->withTwoFactor()->create(['name' => 'Joseph Asamoah']);
    $this->head->assignRole(RoleKey::Headteacher->value);
});

describe('reporting', function () {
    it('lets either side report, and keeps the report', function () {
        $byParent = app(ReportChatThread::class)->handle($this->thread, userOf($this->mother), 'The teacher was rude.');
        $byTeacher = app(ReportChatThread::class)->handle($this->thread, userOf($this->maths), 'Parent is threatening me.');

        expect($byParent->side)->toBe(ChatSide::Guardian)
            ->and($byTeacher->side)->toBe(ChatSide::Staff)
            ->and(fn () => $byParent->delete())->toThrow(LogicException::class);
    });

    it('refuses someone outside the thread and an empty reason', function () {
        expect(fn () => app(ReportChatThread::class)->handle($this->thread, userOf($this->classTeacher), 'Something'))->toThrow(AuthorizationException::class)
            ->and(fn () => app(ReportChatThread::class)->handle($this->thread, userOf($this->mother), ' '))->toThrow(ValidationException::class);
    });

    it('lets the parent report from the app', function () {
        $this->withToken(app(IssueParentToken::class)->handle(userOf($this->mother), 'test'));

        $this->postJson("http://greenhill.localhost/api/v1/messages/{$this->thread->id}/report", ['reason' => 'I felt threatened.'])->assertCreated();

        expect(ChatReport::sole()->reported_by)->toBe(userOf($this->mother)->id);
    });

    it('lets the teacher report from the inbox', function () {
        $this->actingAs(userOf($this->maths));

        Livewire::withQueryParams(['thread' => $this->thread->id])->test(Inbox::class)
            ->set('reportReason', 'Abusive language from the parent.')
            ->call('report')
            ->assertHasNoErrors();

        expect(ChatReport::sole()->side)->toBe(ChatSide::Staff);
    });
});

describe('review by the head', function () {
    it('opens a reported thread and logs it', function () {
        app(ReportChatThread::class)->handle($this->thread, userOf($this->mother), 'The teacher was rude.');

        app(ReviewChatThread::class)->handle($this->head, $this->thread);

        $log = Activity::where('event', 'reviewed')->sole();
        expect($log->causer_id)->toBe($this->head->id)
            ->and($log->subject_id)->toBe($this->thread->id)
            ->and($log->properties['open_reports'])->toHaveCount(1);
    });

    it('needs a recorded complaint for a thread nobody reported', function () {
        expect(fn () => app(ReviewChatThread::class)->handle($this->head, $this->thread))->toThrow(ValidationException::class);

        app(ReviewChatThread::class)->handle($this->head, $this->thread, 'Mother phoned the office on 28 Oct');
        expect(Activity::where('event', 'reviewed')->sole()->properties['complaint'])->toBe('Mother phoned the office on 28 Oct');
    });

    it('is not open to teachers', function () {
        app(ReportChatThread::class)->handle($this->thread, userOf($this->mother), 'The teacher was rude.');

        app(ReviewChatThread::class)->handle(userOf($this->classTeacher), $this->thread);
    })->throws(AuthorizationException::class);

    it('logs every opening on the screen, and closes a report with a note', function () {
        $report = app(ReportChatThread::class)->handle($this->thread, userOf($this->mother), 'The teacher was rude.');
        $this->actingAs($this->head);

        $page = Livewire::test(Review::class)
            ->assertSee('The teacher was rude.')
            ->assertDontSee('Why was Ama punished?')        // not until it is opened
            ->call('openReported', $this->thread->id)
            ->assertSee('Why was Ama punished?')
            ->call('resolve', $report->id)
            ->assertHasErrors("resolution.{$report->id}")
            ->set("resolution.{$report->id}", 'Spoke to both; apology given.')
            ->call('resolve', $report->id)
            ->assertHasNoErrors();

        expect($report->fresh()->resolved_by)->toBe($this->head->id)
            ->and(Activity::where('event', 'reviewed')->count())->toBe(1);

        $page->call('openReported', $this->thread->id); // closed now: needs a complaint
        expect(Activity::where('event', 'reviewed')->count())->toBe(1);
    });

    it('opens an unreported thread only with a complaint, from the search', function () {
        $this->actingAs($this->head);

        Livewire::test(Review::class)
            ->set('childSearch', 'Ama')
            ->assertSee('Akosua Owusu')
            ->call('askComplaint', $this->thread->id)
            ->set('complaint', 'short')
            ->call('openAfterComplaint')
            ->assertHasErrors('complaint')
            ->assertDontSee('Why was Ama punished?')
            ->set('complaint', 'Father complained at the gate on 28 Oct')
            ->call('openAfterComplaint')
            ->assertSee('Why was Ama punished?');
    });

    it('cannot be tricked into showing a thread by setting the property', function () {
        $this->actingAs($this->head);

        Livewire::test(Review::class)->set('openedId', $this->thread->id);
    })->throws(Exception::class);
});

describe('school settings', function () {
    it('saves the reply time, quiet hours and urgent delay, and logs them', function () {
        app(SaveChatSettings::class)->handle($this->school, [
            'response_expectation' => 'We reply within 1 school day.',
            'quiet' => ['start' => '17:00', 'end' => '06:30', 'weekends' => false],
            'urgent_minutes' => 45,
        ]);

        $settings = ChatSettings::for($this->school->fresh());
        expect($settings->responseExpectation())->toBe('We reply within 1 school day.')
            ->and($settings->quietHours()->toArray())->toBe(['start' => '17:00', 'end' => '06:30', 'weekends' => false])
            ->and($settings->urgentSmsMinutes())->toBe(45)
            ->and(Activity::where('event', 'chat_settings_saved')->count())->toBe(1);
    });

    it('refuses an urgent delay outside 5 minutes to a day', function () {
        app(SaveChatSettings::class)->handle($this->school, ['quiet' => ['start' => '18:00', 'end' => '07:00'], 'urgent_minutes' => 2]);
    })->throws(ValidationException::class);

    it('has a settings screen for heads', function () {
        $this->actingAs($this->head);

        Livewire::test(Settings::class)
            ->assertSet('form.response_expectation', 'Teachers usually reply within 2 school days.')
            ->set('form.urgent_minutes', 60)
            ->call('save')
            ->assertHasNoErrors();

        expect(ChatSettings::for($this->school->fresh())->urgentSmsMinutes())->toBe(60);
    });
});

describe('when a teacher leaves', function () {
    it("moves their conversations to the child's class teacher, and logs it", function () {
        app(MarkStaffLeft::class)->handle($this->maths, $this->head);

        $thread = $this->thread->fresh();
        expect($thread->staff_id)->toBe($this->classTeacher->id)
            ->and(ChatRules::isOpen($thread))->toBeTrue()
            ->and(Activity::where('event', 'moved')->sole()->properties['from_staff_id'])->toBe($this->maths->id);
    });

    it('leaves a thread when the class teacher already talks with that family about that child', function () {
        app(OpenChatThread::class)->handle($this->ama, $this->mother, $this->classTeacher);

        app(MarkStaffLeft::class)->handle($this->maths, $this->head);

        expect($this->thread->fresh()->staff_id)->toBe($this->maths->id)
            ->and(ChatThread::count())->toBe(2);
    });
});

describe('the context panel', function () {
    beforeEach(function () {
        app(SetUpDefaultSchemes::class)->handle(AcademicYear::current()->sole());
    });

    it("shows the child's attendance and the marks this teacher may see", function () {
        $this->travelTo('2026-10-27 08:00:00'); // registers lock at 10:00
        register(userOf($this->classTeacher), $this->p4, [$this->ama->id => 'absent'], '2026-10-27');
        $this->travelTo('2026-10-28 08:00:00');
        register(userOf($this->classTeacher), $this->p4, [], '2026-10-28');

        $maths = Subject::where('name', 'Mathematics')->sole();
        $component = TaskRules::schemeFor($this->p4, AcademicYear::current()->sole()->id)->components->firstWhere('name', 'Class tests');
        $task = app(CreateAssessmentTask::class)->handle(userOf($this->maths), Term::current()->sole(), $this->p4, $maths, $component,
            ['name' => 'Fractions test', 'given_on' => '2026-10-20', 'max_mark' => 20]);
        app(SaveScore::class)->handle(userOf($this->maths), $task, $this->ama, '15.0');

        $context = ChatContext::for($this->ama, $this->maths);

        expect($context['attendance'])->toBe(['present' => 1, 'total' => 2])
            ->and(array_column($context['days'], 'status'))->toBe(['present', 'absent'])
            ->and($context['marks'])->toBe([['task' => 'Fractions test', 'subject' => 'Mathematics', 'date' => '20 Oct', 'mark' => '15 / 20']]);
    });

    it('opens from the inbox only when asked', function () {
        $this->actingAs(userOf($this->maths));

        Livewire::withQueryParams(['thread' => $this->thread->id])->test(Inbox::class)
            ->assertDontSeeHtml('data-test="context"')
            ->call('toggleContext')
            ->assertSeeHtml('data-test="context"')
            ->assertSee('Attendance this term');
    });
});
