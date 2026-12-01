<?php

use App\Models\Guardian;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\School;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoMeetingsSeeder;

/*
| Sprint 12: each demo school has a PTA meeting with booking open and families booked, once.
| Under tests only two classes have a class teacher (the full seed gives every class one), so
| this checks the rules rather than the numbers.
*/

it('gives both demo schools a PTA meeting with booking open and times booked, once', function () {
    $this->travelTo('2026-10-28 09:00:00'); // a Wednesday: the meeting is Friday 6 Nov
    $this->seed(DatabaseSeeder::class); // skips the slow seeders under tests
    $this->seed(DemoMeetingsSeeder::class);

    foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->get() as $school) {
        app(CurrentSchool::class)->runFor($school, function () {
            $meeting = PtaMeeting::sole();
            $bookings = PtaBooking::all();

            expect($meeting->meets_on->toDateString())->toBe('2026-11-06')
                ->and($meeting->bookingIsOpen())->toBeTrue()
                ->and($bookings)->not->toBeEmpty()
                // never two families in a slot, nor a parent in two places
                ->and($bookings->groupBy(fn ($b) => "{$b->staff_id} {$b->starts_at}")->every(fn ($g) => $g->count() === 1))->toBeTrue()
                ->and($bookings->groupBy(fn ($b) => "{$b->guardian_id} {$b->starts_at}")->every(fn ($g) => $g->count() === 1))->toBeTrue();
        });
    }

    // The demo parent has one time booked, and the rest to try.
    app(CurrentSchool::class)->runFor(School::where('subdomain', 'greenhill')->sole(), function () {
        $parent = Guardian::whereIn('phone', User::whereNotNull('phone')->whereNull('email')->pluck('phone'))
            ->withCount('links')->orderByDesc('links_count')->firstOrFail();
        expect(PtaBooking::where('guardian_id', $parent->id)->pluck('topic')->all())->toBe(['Reading at home']);
    });

    $before = PtaBooking::withoutGlobalScopes()->count(); // every school: a test, not app code
    $this->seed(DemoMeetingsSeeder::class);
    expect(PtaBooking::withoutGlobalScopes()->count())->toBe($before);
});
