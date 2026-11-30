<?php

/*
| Helpers shared by the chat test files (loaded with require_once, so declared once).
*/

use App\Actions\Academic\CreateAcademicYear;
use App\Actions\Classes\ApplyDefaultClassSubjects;
use App\Actions\Classes\GenerateDefaultClasses;
use App\Actions\Roles\SeedDefaultRoles;
use App\Actions\Staff\AssignClassTeacher;
use App\Actions\Staff\AssignTeacher;
use App\Actions\Students\AdmitStudent;
use App\Actions\Subjects\GenerateDefaultProgrammes;
use App\Enums\AcademicPeriodType;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Enums\SchoolLevel;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Support\Academic\DefaultCalendar;
use App\Support\Tenancy\CurrentSchool;

/**
 * Greenhill with Primary and SHS classes, subjects and programmes, on 28 Oct 2026.
 */
function setUpChatSchool(): School
{
    $test = test();
    $test->travelTo('2026-10-28 09:00:00');
    $school = School::factory()->active()->withLevels(SchoolLevel::Primary, SchoolLevel::Shs)->create(['subdomain' => 'greenhill']);
    app(CurrentSchool::class)->set($school);
    app(SeedDefaultRoles::class)->handle($school);

    $calendar = DefaultCalendar::for(2026, AcademicPeriodType::Term);
    app(CreateAcademicYear::class)->handle($calendar['name'], $calendar['starts_on'], $calendar['ends_on'], $calendar['terms']);
    app(GenerateDefaultClasses::class)->handle();
    app(GenerateDefaultProgrammes::class)->handle();
    app(ApplyDefaultClassSubjects::class)->handle();

    return $school;
}

function chatStream(string $class): Stream
{
    return SchoolClass::where('name', $class)->sole()->streams()->orderBy('name')->firstOrFail();
}

function chatChild(string $first, Stream $stream, ?int $programmeId = null): Student
{
    return app(AdmitStudent::class)->handle(array_filter([
        'first_name' => $first, 'last_name' => 'Owusu', 'stream_id' => $stream->id,
        'admitted_on' => '2026-09-08', 'programme_id' => $programmeId,
    ]));
}

/**
 * A teacher with a login: class teacher of $classOf and/or teacher of the given subjects there.
 *
 * @param  list<string>  $subjects
 */
function chatTeacher(string $name, ?Stream $classOf = null, ?Stream $teaches = null, array $subjects = [], RoleKey $role = RoleKey::SubjectTeacher): Staff
{
    $school = app(CurrentSchool::class)->require();
    $user = User::factory()->for($school)->create(['name' => $name]);
    $user->assignRole(($classOf !== null ? RoleKey::ClassTeacher : $role)->value);
    [$first, $last] = explode(' ', $name, 2);
    $staff = Staff::factory()->for($school)->create(['user_id' => $user->id, 'first_name' => $first, 'last_name' => $last]);

    if ($classOf !== null) {
        app(AssignClassTeacher::class)->handle($classOf, $staff);
    }
    foreach ($subjects as $subject) {
        app(AssignTeacher::class)->handle($teaches ?? $classOf, Subject::where('name', $subject)->sole(), $staff);
    }

    return $staff;
}

/**
 * A guardian of the child with a parent-app login.
 */
function chatParent(Student $child, string $phone = '+233244000111', GuardianAccess $access = GuardianAccess::Full, string $name = 'Akosua Owusu'): Guardian
{
    $school = app(CurrentSchool::class)->require();
    $guardian = Guardian::where('phone', $phone)->first();

    if ($guardian === null) {
        $user = User::factory()->for($school)->create(['name' => $name, 'email' => null, 'phone' => $phone]);
        $user->assignRole(RoleKey::Parent->value);
        $guardian = Guardian::factory()->for($school)->create(['phone' => $phone, 'name' => $name]);
        $guardian->forceFill(['user_id' => $user->id])->save();
    }

    (new GuardianStudent([
        'guardian_id' => $guardian->id, 'student_id' => $child->id, 'relationship' => 'mother', 'access_level' => $access->value,
    ]))->save();

    return $guardian;
}

function userOf(Guardian|Staff $person): User
{
    return User::findOrFail($person->user_id);
}
