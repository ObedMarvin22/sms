<?php

namespace Database\Seeders;

use App\Actions\Announcements\SendAnnouncement;
use App\Actions\Chat\MarkChatThreadRead;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Enums\GuardianAccess;
use App\Models\Announcement;
use App\Models\ChatThread;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use RuntimeException;

/**
 * Demo parent–teacher chat at Greenhill (run by DatabaseSeeder after DemoParentSeeder), through
 * the real Actions:
 *
 * - the demo parent and the demo teacher (Primary 4A's class teacher) talk about the parent's
 *   child in 4A; the last message is the parent's, unread, so the inbox shows a count;
 * - the teacher has written to three other 4A families (they have no app login, so only the
 *   teacher's side shows);
 * - a class notice from the teacher to 4A, which the parent can answer with "Reply privately".
 *
 * Messages are spread over the last few school days. Running it again changes nothing.
 */
class DemoChatSeeder extends Seeder
{
    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoChatSeeder must never run in production.');
        }

        $school = School::where('subdomain', 'greenhill')->first();
        if ($school === null) {
            return;
        }

        $this->currentSchool->runFor($school, fn () => $this->seedSchool());
    }

    private function seedSchool(): void
    {
        $teacherUser = User::where('email', 'teacher@greenhill.test')->first();
        $teacher = $teacherUser === null ? null : Staff::where('user_id', $teacherUser->id)->first();
        $p4a = SchoolClass::where('name', 'Primary 4')->first()?->streams()->orderBy('name')->first();
        if ($teacherUser === null || $teacher === null || $p4a === null) {
            return;
        }

        // The demo parent: the guardian with a parent-app login and a child in 4A (DemoParentSeeder).
        $parentLink = GuardianStudent::with(['guardian', 'student'])
            ->whereIn('student_id', Enrolment::current()->where('stream_id', $p4a->id)->select('student_id'))
            ->whereIn('guardian_id', Guardian::whereNotNull('user_id')->select('id'))
            ->first();
        if ($parentLink === null || ChatThread::where('staff_id', $teacher->id)->whereNotNull('last_message_at')->exists()) {
            return; // nothing to talk about, or already seeded
        }

        $parent = $parentLink->guardian;
        $parentUser = User::findOrFail($parent->user_id);
        $child = $parentLink->student;
        $first = $child->first_name;
        $send = app(SendChatMessage::class);

        $thread = app(OpenChatThread::class)->handle($child, $parent, $teacher);
        $this->at(3, '15:40', fn () => $send->handle($thread, $parentUser, "Good afternoon. {$first} found today's fractions homework confusing. Could you explain what to do?"));
        $this->at(3, '16:05', fn () => $send->handle($thread->refresh(), $teacherUser, "Good afternoon. Thank you for telling me. The task is to colour in the parts of each shape, then write the fraction underneath. I will go over it again with {$first} tomorrow morning."));
        $this->at(3, '16:20', function () use ($send, $thread, $parentUser): void {
            app(MarkChatThreadRead::class)->handle($thread->refresh(), $parentUser);
            $send->handle($thread->refresh(), $parentUser, 'Thank you very much.');
        });
        $this->at(2, '08:10', fn () => app(MarkChatThreadRead::class)->handle($thread->refresh(), $teacherUser));
        $this->at(1, '07:20', fn () => $send->handle($thread->refresh(), $parentUser, "{$first} has a small cough this morning but is fine to come to school. Please let me know if it gets worse."));

        // The teacher's notes to three other families in 4A.
        $notes = [
            'Good morning. %s did very well in this week\'s mental maths. Please keep practising times tables at home.',
            'Good afternoon. %s left a green sweater in class. It is with me and can be collected tomorrow.',
            'Hello. Could %s bring an empty bottle on Friday for our science lesson? Thank you.',
        ];
        $others = GuardianStudent::with(['guardian', 'student'])
            ->whereIn('student_id', Enrolment::current()->where('stream_id', $p4a->id)->select('student_id'))
            ->where('guardian_id', '!=', $parent->id)
            ->where('access_level', '!=', GuardianAccess::None->value)
            ->orderBy('id')->limit(count($notes))->get();
        foreach ($others->values() as $i => $link) {
            $note = sprintf($notes[$i], $link->student->first_name);
            $this->at(2 - min($i, 1), sprintf('%02d:%02d', 10 + $i, 15), fn () => $send->handle(
                app(OpenChatThread::class)->handle($link->student, $link->guardian, $teacher), $teacherUser, $note,
            ));
        }

        // A class notice from the teacher (one-way); the parent can reply privately.
        if (! Announcement::where('sent_by', $teacherUser->id)->exists()) {
            $this->at(1, '12:30', fn () => app(SendAnnouncement::class)->handle($teacherUser, [
                'title' => 'Primary 4A trip to the Accra Zoo',
                'body' => "We visit the Accra Zoo on Friday. Please send a packed lunch and water.\nIf you have a question, reply privately in Messages.",
                'audience' => 'streams',
                'stream_ids' => [(string) $p4a->id],
            ]));
        }
    }

    /**
     * Runs the work as if it were $daysAgo days ago at $time, so the demo has a history.
     */
    private function at(int $daysAgo, string $time, Closure $work): void
    {
        $frozen = Date::hasTestNow() ? Date::getTestNow() : null; // a test's clock, kept
        Date::setTestNow(Date::now()->subDays($daysAgo)->setTimeFromTimeString($time));
        try {
            $work();
        } finally {
            Date::setTestNow($frozen);
        }
    }
}
