<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Model events stay on (no WithoutModelEvents): BelongsToSchool and the activity log need them.
     */
    public function run(): void
    {
        $this->call(DemoSchoolsSeeder::class);
        $this->call(DemoCalendarSeeder::class); // public holidays, a mid-term break and school events
        $this->call(DemoParentSeeder::class); // a ready parent-app login with fees, attendance and news
        $this->call(DemoChatSeeder::class); // parent–teacher conversations and a class notice
        $this->call(DemoPickupSeeder::class); // homework, a pickup person, a restriction, a slip, a document

        // A term of tasks, marks, comments and sheets (about 15 s a school). The other seeder tests
        // skip it to stay quick; it has its own test (DemoAssessmentSeederTest).
        if (! app()->runningUnitTests()) {
            $this->call(DemoAssessmentSeeder::class);
            $this->call(DemoResultsSeeder::class); // results, remarks and published report cards
            $this->call(DemoTimetableSeeder::class); // teachers for every subject and a published timetable
            $this->call(DemoAdmissionsSeeder::class); // applications at every stage, and a place to admit
            $this->call(DemoFeesSeeder::class); // the whole school billed, eight weeks of payments
            $this->call(DemoAttendanceSeeder::class); // a term of registers for the attendance dashboards
            $this->call(DemoMeetingsSeeder::class); // a PTA meeting with booking open, and families booked
            $this->call(DemoHrSeeder::class); // staff files, leave and four weeks of sign-ins
            $this->call(DemoPayrollSeeder::class); // three months of payroll, a proprietor and a bursar login
            $this->call(DemoTransportSeeder::class); // three bus routes, riders and two weeks of trips
        }
    }
}
