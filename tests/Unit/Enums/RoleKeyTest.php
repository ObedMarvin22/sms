<?php

use App\Enums\PermissionKey;
use App\Enums\RoleKey;

// Role and permission names are stored in the database: renaming one breaks existing schools.

it('keeps the stored role names', function () {
    expect(array_column(RoleKey::cases(), 'value'))->toBe([
        'proprietor', 'headteacher', 'administrator', 'bursar', 'class_teacher',
        'subject_teacher', 'house_master', 'gate_staff', 'bus_attendant', 'storekeeper', 'parent',
    ]);
});

it('keeps the stored permission names', function () {
    expect(array_column(PermissionKey::cases(), 'value'))->toBe([
        'settings.manage', 'roles.manage', 'staff.manage', 'students.view', 'students.manage',
        'attendance.take', 'attendance.edit_locked', 'grades.enter', 'grades.approve',
        'fees.manage', 'payments.record', 'finance.view', 'messages.parents',
        'announcements.send', 'pickup.release', 'pickup.restrict', 'boarding.manage',
        'exeat.approve', 'admissions.manage', 'audit.view', 'analytics.view', 'hr.manage', 'leave.approve', 'payroll.manage', 'payroll.approve', 'transport.manage', 'transport.board', 'stores.manage', 'stores.request', 'stores.approve', 'portal.children',
    ]);
});

it('requires two-factor for roles handling money or approvals', function () {
    $twoFactor = array_values(array_filter(RoleKey::cases(), fn (RoleKey $role) => $role->requiresTwoFactor()));

    expect($twoFactor)->toBe([RoleKey::Proprietor, RoleKey::Headteacher, RoleKey::Administrator, RoleKey::Bursar]);
});

it('lists each default permission at most once per role', function () {
    foreach (RoleKey::cases() as $role) {
        $values = array_map(fn (PermissionKey $p) => $p->value, $role->defaultPermissions());

        expect($values)->toBe(array_values(array_unique($values)), "{$role->value} has duplicates");
    }
});

it('gives the proprietor every permission except the parent app', function () {
    $expected = array_values(array_filter(PermissionKey::cases(), fn (PermissionKey $p) => $p !== PermissionKey::PortalChildren));

    expect(RoleKey::Proprietor->defaultPermissions())->toEqualCanonicalizing($expected);
});

it('labels every role', function () {
    expect(RoleKey::Bursar->label())->toBe('Bursar / Accountant')
        ->and(RoleKey::GateStaff->label())->toBe('Gate / pickup staff');
});

it('marks money, approval and admin permissions as sensitive', function () {
    $sensitive = array_values(array_map(
        fn (PermissionKey $p) => $p->value,
        array_filter(PermissionKey::cases(), fn (PermissionKey $p) => $p->isSensitive()),
    ));

    expect($sensitive)->toBe([
        'settings.manage', 'roles.manage', 'staff.manage', 'attendance.edit_locked', 'grades.approve',
        'fees.manage', 'payments.record', 'finance.view', 'pickup.restrict', 'audit.view', 'hr.manage', 'leave.approve',
        'payroll.manage', 'payroll.approve', 'stores.manage', 'stores.approve',
    ]);
});
