<?php

namespace Database\Seeders;

use App\Actions\Calendar\SaveCalendarEvent;
use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\School;
use App\Models\Term;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A school calendar for each demo school (Parent app 2): Ghana's public holidays for the year,
 * a mid-term break in the second term and a few school events, placed from the term dates so
 * they suit whatever day the demo is seeded. Safe to run again: dates already there are kept.
 */
class DemoCalendarSeeder extends Seeder
{
    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoCalendarSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $year = AcademicYear::current()->first();
        $admin = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        if ($year === null || $admin === null) {
            return;
        }
        $save = app(SaveCalendarEvent::class);
        $save->addPublicHolidays($admin, $year);

        $terms = Term::where('academic_year_id', $year->id)->orderBy('starts_on')->get();
        $current = $terms->firstWhere('is_current', true) ?? $terms->first();
        $second = $terms->get(1);

        $events = [];
        if ($current !== null) {
            // A week before the end of this term, and the first Saturday a fortnight in.
            $events[] = ['title' => 'Speech and prize-giving day', 'kind' => 'event', 'starts_on' => $this->weekday($current->ends_on->subDays(7)), 'starts_at' => '10:00', 'note' => 'Parents are welcome. Children wear their full uniform.'];
            $events[] = ['title' => 'PTA meeting', 'kind' => 'event', 'starts_on' => $current->starts_on->addDays(14)->next(CarbonImmutable::SATURDAY)->toDateString(), 'starts_at' => '15:00', 'note' => 'In the school hall.'];
        }
        if ($second !== null) {
            // Wednesday to Friday in the middle of the second term.
            $middle = CarbonImmutable::createFromTimestamp(intdiv($second->starts_on->getTimestamp() + $second->ends_on->getTimestamp(), 2))->startOfWeek()->addDays(2);
            $events[] = ['title' => 'Mid-term break', 'kind' => 'closure', 'starts_on' => $middle->toDateString(), 'ends_on' => $middle->addDays(2)->toDateString(), 'note' => 'School reopens the following Monday.'];
            $events[] = ['title' => 'Inter-house sports day', 'kind' => 'event', 'starts_on' => $this->weekday($middle->subDays(10)), 'starts_at' => '08:00', 'note' => 'Children wear their house colours.'];
        }

        foreach ($events as $event) {
            if (! CalendarEvent::where('title', $event['title'])->whereDate('starts_on', $event['starts_on'])->exists()) {
                $save->handle($admin, $event);
            }
        }
    }

    /**
     * The day, or the Friday before it if it falls at a weekend.
     */
    private function weekday(CarbonImmutable $day): string
    {
        return ($day->isWeekend() ? $day->previous(CarbonImmutable::FRIDAY) : $day)->toDateString();
    }
}
