<?php

namespace App\Enums;

/**
 * Permission names (Spatie permissions are shared by all schools; roles are per school).
 */
enum PermissionKey: string
{
    case SettingsManage = 'settings.manage';
    case RolesManage = 'roles.manage';
    case StaffManage = 'staff.manage';
    case StudentsView = 'students.view';
    case StudentsManage = 'students.manage';
    case AttendanceTake = 'attendance.take';
    case AttendanceEditLocked = 'attendance.edit_locked';
    case GradesEnter = 'grades.enter';
    case GradesApprove = 'grades.approve';
    case FeesManage = 'fees.manage';
    case PaymentsRecord = 'payments.record';
    case FinanceView = 'finance.view';
    case MessagesParents = 'messages.parents';
    case AnnouncementsSend = 'announcements.send';
    case PickupRelease = 'pickup.release';
    case PickupRestrict = 'pickup.restrict';
    case BoardingManage = 'boarding.manage';
    case ExeatApprove = 'exeat.approve';
    case AdmissionsManage = 'admissions.manage';
    case AuditView = 'audit.view';
    case AnalyticsView = 'analytics.view'; // whole-school dashboards (Sprint 13); fee figures also need finance.view
    case HrManage = 'hr.manage'; // staff files, private details, documents, leave types (Sprint 14)
    case LeaveApprove = 'leave.approve'; // approve or decline staff leave (Sprint 14)
    case PayrollManage = 'payroll.manage'; // pay details and preparing the monthly payroll (Sprint 15)
    case PayrollApprove = 'payroll.approve'; // approving the monthly payroll (Sprint 15)
    case TransportManage = 'transport.manage'; // routes, buses, riders, reports (Sprint 16)
    case TransportBoard = 'transport.board'; // marking pupils on and off a bus (Sprint 16)
    case StoresManage = 'stores.manage'; // store items, stock, counter sales, issuing (Sprint 17)
    case StoresRequest = 'stores.request'; // asking the store for items for a department (Sprint 17)
    case StoresApprove = 'stores.approve'; // approving staff requests to the store (Sprint 17)
    case PortalChildren = 'portal.children';

    /**
     * Money, approvals and admin powers. To give or remove a role carrying one of these you must
     * hold it yourself (StaffRules). Everyday teaching permissions are not sensitive.
     */
    public function isSensitive(): bool
    {
        return in_array($this, [
            self::SettingsManage, self::RolesManage, self::StaffManage,
            self::AttendanceEditLocked, self::GradesApprove,
            self::FeesManage, self::PaymentsRecord, self::FinanceView,
            self::PickupRestrict, self::AuditView, self::HrManage, self::LeaveApprove,
            self::PayrollManage, self::PayrollApprove,
            self::StoresManage, self::StoresApprove,
        ], true);
    }
}
