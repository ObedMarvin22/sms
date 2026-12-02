<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Hr\HrFigures;
use App\Actions\Hr\RequestLeave;
use App\Actions\Hr\SaveLeaveType;
use App\Actions\Hr\SaveStaffFile;
use App\Actions\Hr\StaffSignIn;
use App\Enums\RoleKey;
use App\Livewire\Hr\ComingUp;
use App\Livewire\Hr\Overview;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| Sprint 14 (HR) step 6: the HR overview, the staff list download and the dashboard reminder.
| Now is Wednesday 28 Oct 2026.
*/

beforeEach(function () {
    Notification::fake();
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
    $this->hr = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->hr->assignRole(RoleKey::Administrator->value);
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
    $this->mrsAsante = chatTeacher('Abena Asante', classOf: chatStream('Primary 4'));
    $this->mrAddo = chatTeacher('Kojo Addo', teaches: chatStream('Primary 4'), subjects: ['Mathematics']);
    app(SaveStaffFile::class)->handle($this->hr, $this->mrsAsante, 'employment', ['kind' => 'contract', 'department' => 'Upper Primary', 'employed_on' => '2025-09-01', 'contract_ends_on' => '2026-11-20']);
    app(SaveStaffFile::class)->handle($this->hr, $this->mrAddo, 'employment', ['kind' => 'national_service', 'department' => 'Upper Primary', 'employed_on' => '2026-09-01', 'probation_ends_on' => '2026-12-20']);
    app(SaveStaffFile::class)->handle($this->hr, $this->mrsAsante, 'personal', ['ghana_card' => 'GHA-123456789-0']);
});

it('lists staff dates coming up, soonest first, and counts who works here', function () {
    $f = app(HrFigures::class);

    expect(array_map(fn ($i) => [$i['staff']->full_name, $i['what'], $i['on']->toDateString()], $f->comingUp()))->toBe([
        ['Abena Asante', 'Contract ends', '2026-11-20'],
        ['Kojo Addo', 'Probation ends', '2026-12-20'],
    ])->and($f->comingUp(30))->toHaveCount(1)
        ->and($f->headcount())->toMatchArray(['total' => 2, 'kinds' => [['label' => 'Contract', 'count' => 1], ['label' => 'National service', 'count' => 1]]]);
});

it('shows the head the overview, with leave and sign-ins', function () {
    app(SaveLeaveType::class)->setUpDefaults($this->hr);
    $r = app(RequestLeave::class)->ask(userOf($this->mrAddo), $this->mrAddo, LeaveType::where('name', 'Annual leave')->sole()->id, '2026-10-28', '2026-10-29');
    app(RequestLeave::class)->decide($this->head, $r, true);
    app(StaffSignIn::class)->signIn(userOf($this->mrsAsante));

    Livewire::actingAs($this->head)->test(Overview::class)
        ->assertSee('Staff working here')->assertSee('1 contract, 1 national service')
        ->assertSee('Contract ends')->assertSee('20 Nov 2026')->assertSee('Upper Primary')
        ->assertSee('Annual leave')->assertDontSee('Staff list (Excel)'); // only HR staff download

    $this->actingAs(userOf($this->mrAddo))->get('http://greenhill.localhost/hr')->assertForbidden();
});

it('downloads the staff list for HR staff, without private details', function () {
    $this->actingAs($this->hr)->get('http://greenhill.localhost/hr/staff.xlsx')->assertOk()->assertDownload();
    $this->actingAs($this->head)->get('http://greenhill.localhost/hr/staff.xlsx')->assertForbidden();

    expect(file_get_contents(base_path('app/Http/Controllers/StaffListController.php')))->not->toContain('ghana_card')->not->toContain('bank_account');
});

it('reminds HR staff on their dashboard of dates needing attention', function () {
    Livewire::actingAs($this->hr)->test(ComingUp::class)->assertSee('1 staff date needs attention')->assertSee('Abena Asante: contract ends 20 Nov');
    $this->actingAs($this->hr)->get('http://greenhill.localhost/dashboard')->assertSee('hr.coming-up');
    $this->actingAs($this->head)->get('http://greenhill.localhost/dashboard')->assertDontSee('hr.coming-up');
});
