<?php

namespace App\Enums;

use App\Enums\PermissionKey as P;

/**
 * The default school roles (SPEC section 5). The value is the Spatie role name.
 * Platform roles (Orange Tree super admin, support) belong to the console guard.
 */
enum RoleKey: string
{
    case Proprietor = 'proprietor';
    case Headteacher = 'headteacher';
    case Administrator = 'administrator';
    case Bursar = 'bursar';
    case ClassTeacher = 'class_teacher';
    case SubjectTeacher = 'subject_teacher';
    case HouseMaster = 'house_master';
    case GateStaff = 'gate_staff';
    case BusAttendant = 'bus_attendant';
    case Storekeeper = 'storekeeper';
    case Parent = 'parent';

    public function label(): string
    {
        return match ($this) {
            self::Proprietor => 'Proprietor / Owner',
            self::Headteacher => 'Headteacher',
            self::Administrator => 'Administrator / Registrar',
            self::Bursar => 'Bursar / Accountant',
            self::ClassTeacher => 'Class teacher',
            self::SubjectTeacher => 'Subject teacher',
            self::HouseMaster => 'House master / mistress',
            self::GateStaff => 'Gate / pickup staff',
            self::BusAttendant => 'Bus attendant / driver',
            self::Storekeeper => 'Storekeeper',
            self::Parent => 'Parent / Guardian',
        };
    }

    /**
     * Roles handling money or approvals must use two-factor authentication (SPEC section 5).
     */
    public function requiresTwoFactor(): bool
    {
        return in_array($this, [self::Proprietor, self::Headteacher, self::Administrator, self::Bursar], true);
    }

    /**
     * Permissions a new school starts with for this role. Schools may edit them later.
     *
     * @return list<P>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            // Everything except the parent app.
            self::Proprietor => [
                P::SettingsManage, P::RolesManage, P::StaffManage,
                P::StudentsView, P::StudentsManage,
                P::AttendanceTake, P::AttendanceEditLocked,
                P::GradesEnter, P::GradesApprove,
                P::FeesManage, P::PaymentsRecord, P::FinanceView,
                P::MessagesParents, P::AnnouncementsSend,
                P::PickupRelease, P::PickupRestrict,
                P::BoardingManage, P::ExeatApprove,
                P::AdmissionsManage,
                P::AuditView,
                P::AnalyticsView,
                P::HrManage, P::LeaveApprove,
                P::PayrollManage, P::PayrollApprove,
                P::TransportManage, P::TransportBoard,
                P::StoresManage, P::StoresRequest, P::StoresApprove,
            ],
            self::Headteacher => [
                P::SettingsManage, P::RolesManage, P::StaffManage,
                P::StudentsView, P::StudentsManage,
                P::AttendanceTake, P::AttendanceEditLocked,
                P::GradesEnter, P::GradesApprove,
                P::FinanceView,
                P::MessagesParents, P::AnnouncementsSend,
                P::PickupRelease, P::PickupRestrict,
                P::BoardingManage, P::ExeatApprove,
                P::AdmissionsManage,
                P::AuditView,
                P::AnalyticsView,
                P::LeaveApprove,
                P::TransportManage,
                P::StoresRequest, P::StoresApprove,
            ],
            self::Administrator => [
                P::SettingsManage, P::RolesManage, P::StaffManage,
                P::StudentsView, P::StudentsManage,
                P::AttendanceEditLocked,
                P::MessagesParents, P::AnnouncementsSend,
                P::PickupRestrict,
                P::AdmissionsManage,
                P::AuditView,
                P::AnalyticsView,
                P::HrManage,
                P::TransportManage,
                P::StoresManage, P::StoresRequest, P::StoresApprove,
            ],
            self::Bursar => [
                P::StudentsView,
                P::FeesManage, P::PaymentsRecord, P::FinanceView,
                P::PayrollManage,
                P::StoresManage, P::StoresRequest,
            ],
            self::ClassTeacher => [
                P::StudentsView,
                P::AttendanceTake,
                P::GradesEnter,
                P::MessagesParents, P::AnnouncementsSend,
                P::PickupRelease,
                P::StoresRequest,
            ],
            self::SubjectTeacher => [
                P::StudentsView,
                P::GradesEnter,
                P::MessagesParents,
                P::StoresRequest,
            ],
            self::HouseMaster => [
                P::StudentsView,
                P::MessagesParents,
                P::PickupRelease,
                P::BoardingManage, P::ExeatApprove,
                P::StoresRequest,
            ],
            self::GateStaff => [
                P::PickupRelease,
            ],
            self::BusAttendant => [
                P::TransportBoard,
            ],
            self::Storekeeper => [
                P::StoresManage, P::StoresRequest,
            ],
            self::Parent => [
                P::PortalChildren,
            ],
        };
    }
}
