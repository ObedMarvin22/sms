<?php

namespace Database\Seeders;

use App\Actions\Meetings\MeetingRules;
use App\Actions\Meetings\SaveMeeting;
use App\Actions\Meetings\SetMeetingTimes;
use App\Enums\GuardianAccess;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\School;
use App\Models\Staff;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\Meetings\MeetingDay;
use App\Support\Meetings\MeetingSlots;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A PTA meeting for each demo school (Sprint 12): a Friday afternoon three to nine days ahead,
 * with booking open now, so the parent app can be tried at once. About a quarter of families
 * have booked their class teacher, and some a subject teacher too (every teacher keeps free
 * times); class teachers say where to find
 * them, and one teacher is away for part of the afternoon. The demo parent has one time booked
 * and the rest free to try. Safe to run again: a school that has a meeting is left alone.
 */
class DemoMeetingsSeeder extends Seeder
{
    public const TITLE = 'First term PTA meeting';

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoMeetingsSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        $term = Term::current()->first();
        if ($admin === null || $term === null || PtaMeeting::exists()) {
            return;
        }

        $today = CarbonImmutable::today();
        $day = $today->addDays(2)->next(CarbonImmutable::FRIDAY);
        if ($day->gte($term->ends_on)) {
            $day = $term->ends_on->subDay()->previous(CarbonImmutable::FRIDAY);
        }
        if ($day->lte($today)) {
            return; // the term is all but over: no meeting to show
        }

        $meeting = app(SaveMeeting::class)->handle($admin, [
            'title' => self::TITLE, 'meets_on' => $day->toDateString(), 'starts_at' => '14:00', 'ends_at' => '17:00', 'slot_minutes' => '10',
            'break_starts_at' => '15:30', 'break_ends_at' => '15:50',
            'booking_opens_at' => $today->subDay()->setTime(8, 0)->format('Y-m-d\TH:i'),
            'booking_closes_at' => $day->subDay()->setTime(12, 0)->format('Y-m-d\TH:i'),
            'teachers' => PtaMeeting::ALL_TEACHERS,
            'note' => 'Come to your child\'s classroom first. Subject teachers are in the staff room.',
        ]);
        // Booking opened yesterday: its notice has gone.
        $meeting->forceFill(['open_notified_at' => $today->subDay()->setTime(8, 0)])->save();

        $this->teacherTimes($admin, $meeting);
        $count = $this->bookings($meeting);

        $this->command?->info("{$school->name}: ".self::TITLE." on {$meeting->when()}, {$count} times booked.");
    }

    private function teacherTimes(User $admin, PtaMeeting $meeting): void
    {
        $set = app(SetMeetingTimes::class);
        $away = null;
        foreach (MeetingRules::teachers($meeting) as $id => $t) {
            $classRole = collect($t['roles'])->first(fn (string $r) => str_starts_with($r, 'Class teacher, '));
            $place = $classRole !== null ? substr($classRole, strlen('Class teacher, ')).' classroom' : 'Staff room';
            // One subject teacher leaves early for a district meeting.
            $blocked = [];
            if ($classRole === null && $away === null) {
                $away = $id;
                $blocked = ['16:20', '16:30', '16:40', '16:50'];
            }
            $set->handle($admin, $meeting, $t['staff'], $place, $blocked);
        }
    }

    /**
     * Times for about a third of the families, never two at once for one parent.
     */
    private function bookings(PtaMeeting $meeting): int
    {
        $slots = array_column(MeetingSlots::for($meeting), 'start');
        $demoParent = $this->demoParent();
        $topics = ['Reading at home', 'Mathematics homework', 'How she is settling in', 'His handwriting', 'Behaviour in class', 'Choosing subjects next year', 'Extra classes', null, null, null];

        $children = Student::with('currentEnrolment.stream')->whereHas('currentEnrolment')->orderBy('id')->get();
        $guardians = GuardianStudent::where('access_level', '!=', GuardianAccess::None->value)->orderByDesc('is_primary')->orderBy('id')
            ->get()->groupBy('student_id')->map(fn ($links) => $links->first()->guardian_id);

        $taken = [];   // staff id => [start => true]
        $busy = [];    // guardian id => [start => true]
        $blocked = [];
        $count = 0;
        $book = function (Staff $teacher, Student $child, int $guardianId, int $n, ?string $topic) use ($meeting, $slots, &$taken, &$busy, &$blocked, &$count): bool {
            $blocked[$teacher->id] ??= (array) (MeetingDay::setting($meeting, $teacher)->blocked ?? []);
            // Start from a different slot for each family, so times spread through the afternoon.
            for ($i = 0; $i < count($slots); $i++) {
                $start = $slots[($n + $i) % count($slots)];
                if (isset($taken[$teacher->id][$start]) || isset($busy[$guardianId][$start]) || in_array($start, $blocked[$teacher->id], true)) {
                    continue;
                }
                PtaBooking::create(['pta_meeting_id' => $meeting->id, 'staff_id' => $teacher->id, 'starts_at' => "{$start}:00", 'student_id' => $child->id, 'guardian_id' => $guardianId, 'topic' => $topic]);
                $taken[$teacher->id][$start] = $busy[$guardianId][$start] = true;
                $count++;

                return true;
            }

            return false;
        };

        foreach ($children as $child) {
            // Children are enrolled round the classes in turn, so pick by a hash of the id, not
            // every fourth child (which would be the same three classes).
            $n = crc32("demo-meeting-{$child->admission_number}"); // stable on every seed, unlike ids
            $guardianId = $guardians->get($child->id);
            $isDemo = $demoParent !== null && $guardianId === $demoParent->id;
            if ($guardianId === null) {
                continue;
            }
            $teachers = MeetingRules::forStudent($meeting, $child);
            // A quarter of families, and always the first family of each class teacher, so a small school still has some.
            if ($teachers === [] || (! $isDemo && $n % 4 !== 0 && isset($taken[$teachers[0]['staff']->id]))) {
                continue;
            }
            // The demo parent has booked their first child's class teacher only, to try the rest.
            if ($isDemo) {
                if (! PtaBooking::where('guardian_id', $guardianId)->exists()) {
                    $book($teachers[0]['staff'], $child, $guardianId, 1, 'Reading at home');
                }

                continue;
            }
            $book($teachers[0]['staff'], $child, $guardianId, $n, $topics[$n % count($topics)]);
            // Some also see a subject teacher, spread over the subjects so no one fills up.
            if ($n % 12 === 0 && count($teachers) > 1) {
                $book($teachers[1 + intdiv($n, 12) % (count($teachers) - 1)]['staff'], $child, $guardianId, $n + 5, null);
            }
        }

        return $count;
    }

    /**
     * The demo parent-app login (DemoParentSeeder), if it is there.
     */
    private function demoParent(): ?Guardian
    {
        $phones = User::whereNotNull('phone')->whereNull('email')->pluck('phone');

        return Guardian::whereIn('phone', $phones)->withCount('links')->orderByDesc('links_count')->first();
    }
}
