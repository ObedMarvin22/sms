<?php

/*
| Helpers shared by the pickup test files (loaded with require_once, so declared once).
*/

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Pickup\ConfirmPickupPerson;
use App\Actions\Pickup\RegisterPickupPerson;
use App\Enums\SmsStatus;
use App\Models\Guardian;
use App\Models\MessageCreditEntry;
use App\Models\PickupPerson;
use App\Models\SmsMessage;
use App\Models\Student;
use App\Services\Sms\SmsGateway;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\UploadedFile;
use Tests\Fakes\FakeSmsGateway;

/**
 * The chat school with SMS credit and a fake gateway on $this->sms.
 */
function setUpPickupSchool(): void
{
    $test = test();
    $test->school = setUpChatSchool();
    $test->sms = new FakeSmsGateway;
    app()->instance(SmsGateway::class, $test->sms);
    MessageCreditEntry::factory()->for(app(CurrentSchool::class)->require())->create(['units' => 200]);
}

/**
 * @param  list<Student>  $children
 * @param  array<string, mixed>  $data
 */
function addPickupPerson(Guardian $guardian, array $children, array $data = [], bool $photo = true): PickupPerson
{
    return app(RegisterPickupPerson::class)->handle($guardian, [
        'name' => 'Abena Mensah', 'phone' => '0244555666', 'relationship' => 'Aunt', 'kind' => 'relative',
        'student_ids' => array_map(fn (Student $s) => $s->id, $children),
        ...$data,
    ], $photo ? UploadedFile::fake()->image('abena.jpg', 300, 300) : null);
}

/**
 * Registers and confirms with the code the guardian was texted.
 *
 * @param  list<Student>  $children
 * @param  array<string, mixed>  $data
 */
function activePickupPerson(Guardian $guardian, array $children, array $data = []): PickupPerson
{
    $person = addPickupPerson($guardian, $children, $data);

    return app(ConfirmPickupPerson::class)->handle($guardian, $person, (string) test()->sms->lastCodeTo($guardian->phone));
}

function sentSmsCount(): int
{
    return SmsMessage::where('status', '!=', SmsStatus::NotSent->value)->count();
}
