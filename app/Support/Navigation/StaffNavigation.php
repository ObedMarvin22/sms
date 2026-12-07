<?php

namespace App\Support\Navigation;

use App\Enums\PermissionKey;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The staff sidebar, defined in one place and filtered per user and school.
 *
 * An item can be listed before its screen exists: it stays hidden until the route is registered.
 */
final class StaffNavigation
{
    /**
     * @param  list<NavItem>  $items
     */
    public function __construct(private array $items) {}

    public static function default(): self
    {
        return new self([
            new NavItem('Dashboard', 'home', 'dashboard'),

            // Sprint 3: people.
            new NavItem('Students', 'user-group', 'students.index', PermissionKey::StudentsView, 'People'),
            new NavItem('Class lists', 'queue-list', 'class-lists.index', PermissionKey::StudentsView, 'People'),
            new NavItem('Guardians', 'phone', 'guardians.index', PermissionKey::StudentsView, 'People'),
            new NavItem('Change requests', 'pencil-square', 'change-requests.index', PermissionKey::StudentsManage, 'People'),
            new NavItem('Promotion', 'arrow-trending-up', 'students.promotion', PermissionKey::StudentsManage, 'People'),
            new NavItem('Staff', 'users', 'staff.index', PermissionKey::StaffManage, 'People'),
            new NavItem('My bus', 'map-pin', 'transport.bus', 'ride-bus', 'Transport'),
            new NavItem('Transport today', 'signal', 'transport.today', PermissionKey::TransportManage, 'Transport'),
            new NavItem('Routes and buses', 'truck', 'transport.routes', PermissionKey::TransportManage, 'Transport'),
            new NavItem('Bus riders', 'user-group', 'transport.riders', PermissionKey::TransportManage, 'Transport'),
            new NavItem('Transport reports', 'document-chart-bar', 'transport.reports', PermissionKey::TransportManage, 'Transport'),
            new NavItem('Store items', 'archive-box', 'stores.items', PermissionKey::StoresManage, 'Stores'),
            new NavItem('Goods received', 'inbox-arrow-down', 'stores.deliveries', PermissionKey::StoresManage, 'Stores'),
            new NavItem('Monthly payroll', 'calculator', 'payroll.runs', 'view-payroll', 'Payroll', ['payroll.run']),
            new NavItem('Pay details', 'banknotes', 'payroll.pay', 'view-payroll', 'Payroll'),
            new NavItem('HR overview', 'briefcase', 'hr.overview', 'manage-leave', 'HR'),
            new NavItem('Staff today', 'finger-print', 'hr.staff-today', 'manage-leave', 'HR'),
            new NavItem('Leave', 'sun', 'hr.leave', 'manage-leave', 'HR'),
            new NavItem('Leave types', 'calendar-days', 'hr.leave-types', PermissionKey::HrManage, 'HR'),
            new NavItem('My leave', 'calendar', 'leave.mine', 'view-timetable', 'HR'),
            new NavItem('My payslips', 'document-text', 'payroll.mine', 'view-timetable', 'HR'),

            new NavItem('Messages', 'chat-bubble-left-right', 'messages.index', PermissionKey::MessagesParents, 'Parents'),
            new NavItem('Message review', 'shield-check', 'messages.review', PermissionKey::AuditView, 'Parents'),
            new NavItem('Announcements', 'megaphone', 'announcements.index', PermissionKey::AnnouncementsSend, 'Parents'),
            new NavItem('Documents', 'document-duplicate', 'documents.index', PermissionKey::AnnouncementsSend, 'Parents'),
            new NavItem('Permission slips', 'document-check', 'slips.index', PermissionKey::AnnouncementsSend, 'Parents'),
            new NavItem('PTA meetings', 'user-group', 'meetings.index', PermissionKey::SettingsManage, 'Parents', ['meetings.*']),

            new NavItem('Houses', 'home-modern', 'boarding.houses', PermissionKey::BoardingManage, 'Boarding'),
            new NavItem('Exeats', 'arrow-right-start-on-rectangle', 'boarding.exeats', PermissionKey::ExeatApprove, 'Boarding'),
            new NavItem('Handover', 'hand-raised', 'pickup.handover', PermissionKey::PickupRelease, 'Pickup'),
            new NavItem('Restrictions', 'no-symbol', 'pickup.restrictions', PermissionKey::PickupRestrict, 'Pickup'),
            new NavItem('Register', 'check-circle', 'attendance.register', PermissionKey::AttendanceTake, 'Attendance'),
            new NavItem("Today's attendance", 'chart-bar', 'attendance.today', PermissionKey::AttendanceEditLocked, 'Attendance'),
            new NavItem('Marks', 'pencil-square', 'assessment.index', 'enter-grades', 'Assessment', ['assessment.tasks', 'assessment.marks', 'assessment.comments']),
            new NavItem('Homework', 'book-open', 'homework.index', 'enter-grades', 'Assessment'),
            new NavItem('Progress', 'chart-bar-square', 'assessment.progress', PermissionKey::GradesApprove, 'Assessment'),
            new NavItem('Results', 'trophy', 'results.index', 'enter-grades', 'Assessment'),
            new NavItem('Remarks', 'chat-bubble-bottom-center-text', 'results.remarks', 'enter-grades', 'Assessment'),
            new NavItem('Report cards', 'document-text', 'results.report-cards', PermissionKey::GradesApprove, 'Assessment'),
            new NavItem('Teaching assignments', 'clipboard-document-list', 'staff.assignments', PermissionKey::StaffManage, 'People'),

            // Sprint 9: finance reports.
            new NavItem('Attendance', 'chart-bar', 'analytics.attendance', PermissionKey::AnalyticsView, 'Analytics'),
            new NavItem('Fees', 'banknotes', 'analytics.fees', 'view-fee-analytics', 'Analytics'),
            new NavItem('Results', 'trophy', 'analytics.results', PermissionKey::AnalyticsView, 'Analytics'),
            new NavItem('Pupils and families', 'user-group', 'analytics.people', PermissionKey::AnalyticsView, 'Analytics'),
            new NavItem('Collections', 'banknotes', 'reports.collections', PermissionKey::FinanceView, 'Reports'),
            new NavItem('Debtors', 'exclamation-circle', 'reports.debtors', PermissionKey::FinanceView, 'Reports'),
            new NavItem('Term billing', 'chart-pie', 'reports.billing', PermissionKey::FinanceView, 'Reports'),
            new NavItem('Paystack checks', 'shield-check', 'reports.paystack', PermissionKey::FinanceView, 'Reports'),

            // Sprint 4: fees.
            new NavItem('Payments', 'banknotes', 'fees.payments', 'view-payments', 'Fees'),
            new NavItem('Billing', 'document-text', 'fees.billing', PermissionKey::FinanceView, 'Fees'),
            new NavItem('Fee structures', 'table-cells', 'fees.structures', PermissionKey::FinanceView, 'Fees'),
            new NavItem('Fee items', 'tag', 'fees.items', PermissionKey::FinanceView, 'Fees'),
            new NavItem('Discounts', 'receipt-percent', 'fees.discounts', PermissionKey::FinanceView, 'Fees'),
            new NavItem('Instalment plans', 'calendar', 'fees.plans', PermissionKey::FinanceView, 'Fees'),
            new NavItem('Messages', 'chat-bubble-left-right', 'fees.messages', PermissionKey::FinanceView, 'Fees'),

            // Sprint 2: school setup (route names fixed as each screen is built).
            new NavItem('Setup checklist', 'clipboard-document-check', 'setup', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('School profile', 'building-library', 'school.profile', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Academic years', 'calendar-days', 'academic-years.index', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('School calendar', 'calendar', 'calendar.index', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Applications', 'inbox-stack', 'admissions.applications', 'view-applications', 'Admissions', ['admissions.application']),
            new NavItem('Open admissions', 'inbox-arrow-down', 'admissions.intakes', PermissionKey::AdmissionsManage, 'Admissions'),
            new NavItem('Timetable', 'calendar-days', 'timetable.view', 'view-timetable', 'Timetable'),
            new NavItem('My PTA meetings', 'chat-bubble-left-right', 'meetings.mine', 'view-timetable', 'Timetable'),
            new NavItem('Build the timetable', 'table-cells', 'timetable.build', PermissionKey::SettingsManage, 'Timetable'),
            new NavItem('Bell schedules', 'clock', 'timetable.bell-schedules', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Periods a week', 'queue-list', 'timetable.targets', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Classes', 'rectangle-group', 'classes.index', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Subjects', 'book-open', 'subjects.index', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Class subjects', 'table-cells', 'class-subjects.index', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Assessment', 'chart-pie', 'assessment.schemes', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Grading', 'academic-cap', 'grading.scales', PermissionKey::SettingsManage, 'School setup'),
            new NavItem('Message settings', 'chat-bubble-left-ellipsis', 'settings.messages', PermissionKey::SettingsManage, 'School setup'),
        ]);
    }

    /**
     * Items this user may see in the current school, grouped by heading (null = no heading).
     *
     * @return array<string, list<NavItem>> heading => items ('' for ungrouped)
     */
    public function forUser(?User $user): array
    {
        $groups = [];

        foreach ($this->items as $item) {
            if (! Route::has($item->route)) {
                continue;
            }

            $ability = $item->permission instanceof PermissionKey ? $item->permission->value : $item->permission;
            if ($ability !== null && ! $user?->can($ability)) {
                continue;
            }

            $groups[$item->group ?? ''][] = $item;
        }

        return $groups;
    }
}
