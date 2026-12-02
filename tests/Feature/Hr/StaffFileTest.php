<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\SaveStaffFile;
use App\Enums\PayMethod;
use App\Enums\RoleKey;
use App\Enums\StaffKind;
use App\Livewire\Staff\File;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| Sprint 14 (HR) step 1: the staff file. Private details are encrypted, seen only by staff who
| manage HR and by the person themself, and logged by field name only.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->hr = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->hr->assignRole(RoleKey::Administrator->value); // hr.manage
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value); // staff.manage, not hr.manage
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
});

function fileSave(string $section, array $data, ?User $by = null): Staff
{
    return app(SaveStaffFile::class)->handle($by ?? test()->hr, test()->mrsAsante, $section, $data);
}

function personalDetails(array $data = []): array
{
    return ['date_of_birth' => '1988-04-12', 'ghana_card' => 'gha-123456789-0', 'ssnit_number' => 'c123456789012', 'address' => 'Hse 12, Adenta',
        'next_of_kin_name' => 'Kwame Asante', 'next_of_kin_relationship' => 'Husband', 'next_of_kin_phone' => '0244123456', ...$data];
}

it('saves employment details and qualifications, logged', function () {
    fileSave('employment', [
        'kind' => 'contract', 'job_title' => 'Class teacher', 'department' => 'Upper Primary', 'grade' => 'Senior Teacher',
        'employed_on' => '2024-09-02', 'probation_ends_on' => '2025-03-02', 'contract_ends_on' => '2027-08-31',
        'qualifications' => [['name' => 'B.Ed. Basic Education', 'institution' => 'UEW', 'year' => '2012'], ['name' => '', 'institution' => '', 'year' => '']],
    ]);
    $staff = $this->mrsAsante->fresh();

    expect($staff->kind)->toBe(StaffKind::Contract)->and($staff->contract_ends_on->toDateString())->toBe('2027-08-31')
        ->and($staff->qualifications)->toEqual([['name' => 'B.Ed. Basic Education', 'institution' => 'UEW', 'year' => '2012']])
        ->and(Activity::where(['log_name' => 'staff', 'event' => 'updated', 'subject_id' => $staff->id])->latest('id')->first()->attribute_changes['attributes'])->toMatchArray(['kind' => 'contract', 'department' => 'Upper Primary']);
});

it('keeps private details encrypted, and logs which changed but never their values', function () {
    fileSave('personal', personalDetails());
    fileSave('pay', ['pay_method' => 'bank', 'bank_name' => 'GCB Bank', 'bank_branch' => 'Adenta', 'bank_account' => '1021 3040 5060', 'momo_number' => '']);
    $staff = $this->mrsAsante->fresh();
    $raw = DB::table('staff')->where('id', $staff->id)->first();

    expect($staff->ghana_card)->toBe('GHA-123456789-0')->and($staff->ssnit_number)->toBe('C123456789012')
        ->and($staff->next_of_kin_phone)->toBe('+233244123456')->and($staff->bank_account)->toBe('102130405060')
        ->and($staff->pay_method)->toBe(PayMethod::Bank)
        ->and($raw->ghana_card)->not->toContain('123456789')->and($raw->bank_account)->not->toContain('102130405060')->and($raw->date_of_birth)->not->toContain('1988');

    $logged = Activity::all()->map(fn ($a) => json_encode($a->properties).json_encode($a->attribute_changes))->join(' ');
    expect($logged)->not->toContain('123456789')->not->toContain('102130405060')->not->toContain('1988-04-12')
        ->and(Activity::where('event', 'private_details_changed')->get()->pluck('properties.fields')->all())->toBe([
            ['date_of_birth', 'ghana_card', 'ssnit_number', 'address'], ['bank_account'],
        ]);
});

it('refuses wrong numbers and missing pay details', function (string $section, array $data, string $field) {
    expect(fn () => fileSave($section, $data))->toThrow(ValidationException::class);
    try {
        fileSave($section, $data);
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($field);
    }
})->with([
    'ghana card' => ['personal', personalDetails(['ghana_card' => 'GHA-12345']), 'ghana_card'],
    'ssnit' => ['personal', personalDetails(['ssnit_number' => '123456789012']), 'ssnit_number'],
    'too young' => ['personal', personalDetails(['date_of_birth' => '2020-01-01']), 'date_of_birth'],
    'kin phone' => ['personal', personalDetails(['next_of_kin_phone' => '12']), 'next_of_kin_phone'],
    'contract end' => ['employment', ['kind' => 'contract', 'employed_on' => '2024-09-02'], 'contract_ends_on'],
    'probation' => ['employment', ['kind' => 'permanent', 'employed_on' => '2024-09-02', 'probation_ends_on' => '2024-01-01'], 'probation_ends_on'],
    'bank' => ['pay', ['pay_method' => 'bank', 'bank_name' => 'GCB Bank', 'bank_account' => ''], 'bank_account'],
    'momo' => ['pay', ['pay_method' => 'momo', 'momo_number' => ''], 'momo_number'],
]);

it('lets only staff who manage HR change a file', function () {
    expect(fn () => fileSave('employment', ['kind' => 'permanent'], $this->head))->toThrow(AuthorizationException::class)
        ->and(fn () => fileSave('employment', ['kind' => 'permanent'], userOf($this->mrsAsante)))->toThrow(AuthorizationException::class);
});

describe('the page', function () {
    beforeEach(fn () => fileSave('personal', personalDetails()));

    it('shows HR staff everything, with edit buttons', function () {
        Livewire::actingAs($this->hr)->test(File::class, ['staff' => $this->mrsAsante->id])
            ->assertSee('Abena Asante')->assertSee('GHA-123456789-0')->assertSee('Edit')
            ->call('edit', 'pay')->set('form.pay_method', 'momo')->set('form.momo_number', '0201234567')->call('save')->assertHasNoErrors();

        expect($this->mrsAsante->fresh()->momo_number)->toBe('+233201234567');
    });

    it('shows the head the file without private details', function () {
        Livewire::actingAs($this->head)->test(File::class, ['staff' => $this->mrsAsante->id])
            ->assertSee('Employment')->assertSee('Personal and pay details are private')->assertDontSee('GHA-123456789-0')
            ->call('edit', 'personal')->assertForbidden();
    });

    it('shows staff their own file, private parts included, read-only', function () {
        $this->actingAs(userOf($this->mrsAsante))->get('http://greenhill.localhost/my-staff-file')->assertOk()
            ->assertSee('GHA-123456789-0')->assertSee('speak to the school office')->assertDontSee('wire:click="edit(');
    });

    it('keeps other teachers out of a colleague\'s file', function () {
        $this->actingAs(userOf($this->mrAddo))->get("http://greenhill.localhost/staff/{$this->mrsAsante->id}/file")->assertForbidden();
        $this->actingAs($this->head)->get("http://greenhill.localhost/staff/{$this->mrsAsante->id}/file")->assertOk();
    });
});
