<?php

use App\Enums\CalendarEventKind;
use App\Models\CalendarEvent;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCalendarSeeder;

/*
| Parent app 2: each demo school has a calendar to show, once.
*/

it('gives both demo schools holidays, a mid-term break and events, once', function () {
    $this->travelTo('2026-10-28 09:00:00');
    $this->seed(DatabaseSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () {
            expect(CalendarEvent::where('kind', CalendarEventKind::Holiday->value)->count())->toBeGreaterThan(8)
                ->and(CalendarEvent::where('title', 'Mid-term break')->sole()->starts_on->isWednesday())->toBeTrue()
                ->and(CalendarEvent::where('title', 'Speech and prize-giving day')->sole()->starts_on->isWeekday())->toBeTrue()
                ->and(CalendarEvent::where('title', 'PTA meeting')->sole()->starts_at)->toBe('15:00:00');
        });
    }

    $before = CalendarEvent::withoutGlobalScopes()->count(); // every school: a test, not app code
    $this->seed(DemoCalendarSeeder::class);
    expect(CalendarEvent::withoutGlobalScopes()->count())->toBe($before);
});
