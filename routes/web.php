<?php

use App\Enums\PermissionKey;
use App\Http\Controllers\AdmissionDocumentController;
use App\Http\Controllers\AnalyticsExportController;
use App\Http\Controllers\ChatAttachmentController;
use App\Http\Controllers\ChatReviewAttachmentController;
use App\Http\Controllers\ClassListPdfController;
use App\Http\Controllers\HomeworkFileController;
use App\Http\Controllers\MeetingDayPdfController;
use App\Http\Controllers\ParentAppController;
use App\Http\Controllers\PaymentProofController;
use App\Http\Controllers\PayrollFilesController;
use App\Http\Controllers\PayslipPdfController;
use App\Http\Controllers\PaystackReturnController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\PickupPhotoController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ReportCardPdfController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\SaasInvoicePdfController;
use App\Http\Controllers\SchoolDocumentFileController;
use App\Http\Controllers\SchoolLogoController;
use App\Http\Controllers\StaffDocumentController;
use App\Http\Controllers\StaffListController;
use App\Http\Controllers\StaffPushSubscriptionController;
use App\Http\Controllers\StatementPdfController;
use App\Http\Controllers\StudentImportTemplateController;
use App\Http\Controllers\TimetablePdfController;
use App\Http\Controllers\TransportReportController;
use App\Livewire\Academic\CreateYear as CreateAcademicYear;
use App\Livewire\Academic\Years as AcademicYears;
use App\Livewire\Admissions\Applications as AdmissionApplications;
use App\Livewire\Admissions\ApplicationShow as AdmissionApplicationShow;
use App\Livewire\Admissions\Apply as AdmissionApply;
use App\Livewire\Admissions\Intakes as AdmissionIntakes;
use App\Livewire\Admissions\Track as AdmissionTrack;
use App\Livewire\Analytics\Attendance as AnalyticsAttendance;
use App\Livewire\Analytics\Fees as AnalyticsFees;
use App\Livewire\Analytics\People as AnalyticsPeople;
use App\Livewire\Analytics\Results as AnalyticsResults;
use App\Livewire\Announcements\Documents as AnnouncementDocuments;
use App\Livewire\Announcements\Index as AnnouncementsIndex;
use App\Livewire\Announcements\Slips as PermissionSlipsScreen;
use App\Livewire\Assessment\ClassTasks as AssessmentClassTasks;
use App\Livewire\Assessment\CommentSheet as AssessmentCommentSheet;
use App\Livewire\Assessment\MarkSheet as AssessmentMarkSheet;
use App\Livewire\Assessment\MyClasses as AssessmentMyClasses;
use App\Livewire\Assessment\Progress as AssessmentProgress;
use App\Livewire\Assessment\Schemes as AssessmentSchemes;
use App\Livewire\Attendance\Register as AttendanceRegister;
use App\Livewire\Attendance\Today as AttendanceToday;
use App\Livewire\Boarding\Exeats as BoardingExeats;
use App\Livewire\Boarding\Houses as BoardingHouses;
use App\Livewire\Calendar\Index as CalendarIndex;
use App\Livewire\Chat\Inbox as ChatInbox;
use App\Livewire\Chat\Review as ChatReview;
use App\Livewire\Chat\Settings as ChatSettingsScreen;
use App\Livewire\Classes\Index as ClassesIndex;
use App\Livewire\Classes\Subjects as ClassSubjects;
use App\Livewire\Console\Invoices as ConsoleInvoices;
use App\Livewire\Console\Login as ConsoleLogin;
use App\Livewire\Console\PayrollRates as ConsolePayrollRates;
use App\Livewire\Console\Plans as ConsolePlans;
use App\Livewire\Console\Schools\Billing as ConsoleSchoolBilling;
use App\Livewire\Console\Schools\Create as ConsoleSchoolsCreate;
use App\Livewire\Console\Schools\Index as ConsoleSchoolsIndex;
use App\Livewire\Console\Schools\Payments as ConsoleSchoolPayments;
use App\Livewire\Console\Schools\Sms as ConsoleSchoolSms;
use App\Livewire\Fees\Billing as FeeBilling;
use App\Livewire\Fees\Discounts as FeeDiscounts;
use App\Livewire\Fees\InstalmentPlans as FeeInstalmentPlans;
use App\Livewire\Fees\Items as FeeItems;
use App\Livewire\Fees\Messages as FeeMessages;
use App\Livewire\Fees\Payments as FeePayments;
use App\Livewire\Fees\Structures as FeeStructures;
use App\Livewire\Grading\Scales as GradingScales;
use App\Livewire\Guardians\ChangeRequests as GuardianChangeRequests;
use App\Livewire\Guardians\Index as GuardiansIndex;
use App\Livewire\Homework\Index as HomeworkIndex;
use App\Livewire\Hr\Leave as HrLeave;
use App\Livewire\Hr\LeaveTypes as HrLeaveTypes;
use App\Livewire\Hr\MyLeave as HrMyLeave;
use App\Livewire\Hr\Overview as HrOverview;
use App\Livewire\Hr\StaffToday as HrStaffToday;
use App\Livewire\Invitations\AcceptInvitation;
use App\Livewire\Meetings\Day as MeetingsDay;
use App\Livewire\Meetings\Index as MeetingsIndex;
use App\Livewire\Meetings\MyTimes as MeetingsMyTimes;
use App\Livewire\Payroll\MyPayslips as PayrollMyPayslips;
use App\Livewire\Payroll\PayDetailsPage as PayrollPayDetails;
use App\Livewire\Payroll\Runs as PayrollRuns;
use App\Livewire\Payroll\RunShow as PayrollRunShow;
use App\Livewire\Pickup\Handover as PickupHandover;
use App\Livewire\Pickup\Restrictions as PickupRestrictions;
use App\Livewire\Reports\Billing as ReportsBilling;
use App\Livewire\Reports\Collections as ReportsCollections;
use App\Livewire\Reports\Debtors as ReportsDebtors;
use App\Livewire\Reports\Paystack as ReportsPaystack;
use App\Livewire\Results\ClassResults as ResultsClassResults;
use App\Livewire\Results\Remarks as ResultsRemarks;
use App\Livewire\Results\ReportCards as ResultsReportCards;
use App\Livewire\School\Profile as SchoolProfile;
use App\Livewire\Setup\Wizard as SetupWizard;
use App\Livewire\Staff\File as StaffFile;
use App\Livewire\Staff\Index as StaffIndex;
use App\Livewire\Staff\TeachingAssignments as StaffTeachingAssignments;
use App\Livewire\Stores\Deliveries as StoreDeliveries;
use App\Livewire\Stores\Items as StoreItems;
use App\Livewire\Students\ClassList as StudentsClassList;
use App\Livewire\Students\Import as StudentsImport;
use App\Livewire\Students\Index as StudentsIndex;
use App\Livewire\Students\Promotion as StudentsPromotion;
use App\Livewire\Students\Show as StudentsShow;
use App\Livewire\Subjects\Index as SubjectsIndex;
use App\Livewire\Subjects\Programmes as SubjectsProgrammes;
use App\Livewire\Timetable\BellSchedules;
use App\Livewire\Timetable\Builder as TimetableBuilder;
use App\Livewire\Timetable\PeriodTargets;
use App\Livewire\Timetable\View as TimetableView;
use App\Livewire\Transport\Bus as TransportBus;
use App\Livewire\Transport\Reports as TransportReports;
use App\Livewire\Transport\Riders as TransportRiders;
use App\Livewire\Transport\Routes as TransportRoutes;
use App\Livewire\Transport\Today as TransportToday;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
| Orange Tree console: admin.APP_BASE_DOMAIN, "platform" guard, no school.
| Registered first so "admin" is never treated as a school subdomain.
*/
Route::domain('admin.'.config('app.base_domain'))
    ->name('console.')
    ->group(function () {
        Route::livewire('login', ConsoleLogin::class)->middleware('guest:platform')->name('login');

        Route::middleware('auth:platform')->group(function () {
            Route::redirect('/', '/schools')->name('home');
            Route::livewire('schools', ConsoleSchoolsIndex::class)->name('schools.index');
            Route::livewire('schools/create', ConsoleSchoolsCreate::class)->name('schools.create');
            Route::livewire('schools/{school}/payments', ConsoleSchoolPayments::class)->name('schools.payments');
            Route::livewire('schools/{school}/sms', ConsoleSchoolSms::class)->name('schools.sms');

            // Orange Tree's billing of schools: view-billing to look, manage-billing to change.
            Route::livewire('schools/{school}/billing', ConsoleSchoolBilling::class)->name('schools.billing');
            Route::livewire('plans', ConsolePlans::class)->name('plans');
            Route::livewire('payroll-rates', ConsolePayrollRates::class)->name('payroll-rates');
            Route::livewire('invoices', ConsoleInvoices::class)->name('invoices');
            Route::get('invoices/{invoice}/pdf', SaasInvoicePdfController::class)->name('invoices.pdf');

            Route::post('logout', function (Request $request) {
                Auth::guard('platform')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('console.login');
            })->name('logout');
        });
    });

/*
| School routes: {school}.APP_BASE_DOMAIN, resolved by the IdentifySchool middleware ("school").
| Registered before the bare-domain routes so a subdomain never falls through to them.
| Fortify's auth routes join this group through config/fortify.php (domain + middleware).
*/
Route::domain('{school}.'.config('app.base_domain'))
    ->middleware(['school', 'school.member'])
    ->group(function () {
        Route::redirect('/', '/login')->name('school.home');

        // This school's logo only (private disk). Public: the login page shows it.
        Route::get('branding/logo', SchoolLogoController::class)->name('school.logo');

        // The parent app (Vue, resources/js/parent). Public shell: sign-in happens in the app,
        // against /api/v1. Screens use hash URLs (/parent#/children/5), so one page serves all.
        Route::get('parent', [ParentAppController::class, 'page'])->name('parent.app');
        Route::get('parent/manifest.webmanifest', [ParentAppController::class, 'manifest'])->name('parent.manifest');
        Route::get('parent/icon-{size}.png', [ParentAppController::class, 'icon'])->whereNumber('size')->name('parent.icon');
        Route::get('parent/sw.js', [ParentAppController::class, 'serviceWorker'])->name('parent.sw');

        // Where Paystack sends a parent back after paying (public: parents may not be signed in).
        Route::get('pay/return', PaystackReturnController::class)->name('paystack.return');

        // Online admissions (Sprint 11): applying needs no account; the tracking page needs the
        // private key from the parent's link.
        Route::livewire('apply', AdmissionApply::class)->name('admissions.apply');
        Route::livewire('apply/{reference}', AdmissionTrack::class)->where('reference', '[A-Za-z0-9-]{5,30}')->name('admissions.track');

        // Signed, single-use link from SchoolInvitation (App\Support\Invitations\InvitationLink).
        Route::livewire('invitation/{user}/{fingerprint}', AcceptInvitation::class)
            ->middleware('signed')
            ->name('invitation.accept');

        // Staff screens. Settings (incl. two-factor setup) are in routes/settings.php, outside
        // this group, so staff who must set up two-factor can still reach them.
        // saas.read-only: banner for an overdue Orange Tree invoice; no changes once locked.
        Route::middleware(['auth', 'verified', 'two-factor.required', 'saas.read-only'])->group(function () {
            Route::view('dashboard', 'dashboard')->name('dashboard');

            // Staff files (Sprint 14). Who sees which file, and its private parts: StaffFileAccess.
            Route::middleware(['can:view-staff-files', 'school.ready'])->group(function () {
                Route::livewire('my-staff-file', StaffFile::class)->name('staff.mine');
                Route::livewire('staff/{staff}/file', StaffFile::class)->whereNumber('staff')->name('staff.file');
                Route::get('staff/{staff}/documents/{document}', StaffDocumentController::class)->whereNumber(['staff', 'document'])->name('staff.document');
            });
            Route::middleware(['can:'.PermissionKey::HrManage->value, 'school.ready'])->group(function () {
                Route::livewire('hr/leave-types', HrLeaveTypes::class)->name('hr.leave-types');
                Route::get('hr/staff.xlsx', StaffListController::class)->name('hr.staff-list');
            });
            // Payslips (Sprint 15): a person's own once approved, or payroll staff; checked in the controller.
            Route::middleware(['can:view-payslips', 'school.ready'])->group(function () {
                Route::livewire('my-payslips', PayrollMyPayslips::class)->name('payroll.mine');
                Route::get('payslips/{payslip}.pdf', [PayslipPdfController::class, 'one'])->whereNumber('payslip')->name('payroll.payslip');
            });
            // Inventory and stores (Sprint 17).
            Route::middleware(['can:'.PermissionKey::StoresManage->value, 'school.ready'])->group(function () {
                Route::livewire('stores/items', StoreItems::class)->name('stores.items');
                Route::livewire('stores/deliveries', StoreDeliveries::class)->name('stores.deliveries');
            });

            // Transport (Sprint 16).
            Route::middleware(['can:'.PermissionKey::TransportManage->value, 'school.ready'])->group(function () {
                Route::livewire('transport/routes', TransportRoutes::class)->name('transport.routes');
                Route::livewire('transport/riders', TransportRiders::class)->name('transport.riders');
                Route::livewire('transport/today', TransportToday::class)->name('transport.today');
                Route::livewire('transport/reports', TransportReports::class)->name('transport.reports');
                Route::get('transport/reports/{report}/export', TransportReportController::class)->whereIn('report', ['riders', 'trips', 'handovers'])->name('transport.reports.export');
            });
            Route::middleware(['can:ride-bus', 'school.ready'])->group(function () {
                Route::livewire('transport/bus', TransportBus::class)->name('transport.bus');
                Route::get('transport/photos/{kind}/{id}', PickupPhotoController::class)->whereIn('kind', ['person', 'substitute', 'restriction'])->whereNumber('id')->name('transport.photo');
            });
            Route::middleware(['can:view-payroll', 'school.ready'])->group(function () {
                Route::livewire('payroll/pay', PayrollPayDetails::class)->name('payroll.pay');
                Route::livewire('payroll', PayrollRuns::class)->name('payroll.runs');
                Route::livewire('payroll/{run}', PayrollRunShow::class)->whereNumber('run')->name('payroll.run');
                Route::get('payroll/{run}/payslips.pdf', [PayslipPdfController::class, 'all'])->whereNumber('run')->name('payroll.payslips');
                Route::get('payroll/{run}/files/{file}', PayrollFilesController::class)->whereNumber('run')->whereIn('file', ['payments', 'ssnit', 'tier2', 'paye'])->name('payroll.file');
            });
            Route::middleware(['can:manage-leave', 'school.ready'])->group(function () {
                Route::livewire('hr/leave', HrLeave::class)->name('hr.leave');
                Route::livewire('hr/staff-today', HrStaffToday::class)->name('hr.staff-today');
                Route::livewire('hr', HrOverview::class)->name('hr.overview');
            });

            // Online admissions (Sprint 11).
            Route::middleware(['can:'.PermissionKey::AdmissionsManage->value, 'school.ready'])->group(function () {
                Route::livewire('admissions/intakes', AdmissionIntakes::class)->name('admissions.intakes');
            });
            // Admissions staff decide; staff who record payments can open one to mark the fee paid.
            Route::middleware(['can:view-applications', 'school.ready'])->group(function () {
                Route::livewire('admissions/applications', AdmissionApplications::class)->name('admissions.applications');
                Route::livewire('admissions/applications/{application}', AdmissionApplicationShow::class)->whereNumber('application')->name('admissions.application');
                Route::get('admissions/applications/{application}/documents/{document}', AdmissionDocumentController::class)
                    ->whereNumber(['application', 'document'])->name('admissions.document');
            });

            // The timetable (Sprint 10): teachers see the published one; who may see which
            // class or teacher is checked inside (TimetableAccess).
            Route::middleware(['can:view-timetable', 'school.ready'])->group(function () {
                Route::livewire('timetable', TimetableView::class)->name('timetable.view');
                Route::livewire('pta-meetings/mine', MeetingsMyTimes::class)->name('meetings.mine');
                Route::livewire('my-leave', HrMyLeave::class)->name('leave.mine');
                Route::livewire('pta-meetings/{meeting}/day', MeetingsDay::class)->whereNumber('meeting')->name('meetings.day');
                Route::get('pta-meetings/{meeting}/day.pdf', MeetingDayPdfController::class)->whereNumber('meeting')->name('meetings.day.pdf');
                Route::get('timetable/class/{stream}.pdf', [TimetablePdfController::class, 'stream'])->whereNumber('stream')->name('timetable.pdf.class');
                Route::get('timetable/teacher/{staff}.pdf', [TimetablePdfController::class, 'teacher'])->whereNumber('staff')->name('timetable.pdf.teacher');
                Route::get('timetable/school.pdf', [TimetablePdfController::class, 'school'])->name('timetable.pdf.school');
            });

            // Student screens need a current term and a class first (setup wizard).
            Route::middleware(['can:'.PermissionKey::StudentsView->value, 'school.ready'])->group(function () {
                Route::livewire('students', StudentsIndex::class)->name('students.index');
                Route::middleware('can:'.PermissionKey::StudentsManage->value)->group(function () {
                    Route::livewire('students/promotion', StudentsPromotion::class)->name('students.promotion');
                    Route::livewire('change-requests', GuardianChangeRequests::class)->name('change-requests.index');
                    Route::livewire('students/import', StudentsImport::class)->name('students.import');
                    Route::get('students/import/template', StudentImportTemplateController::class)->name('students.import.template');
                });
                Route::livewire('students/{student}', StudentsShow::class)->name('students.show');
                Route::livewire('guardians', GuardiansIndex::class)->name('guardians.index');
                Route::livewire('class-lists', StudentsClassList::class)->name('class-lists.index');
                Route::get('class-lists/{stream}/pdf', ClassListPdfController::class)->name('class-lists.pdf');
            });

            // Registers need a current term and classes. take-attendance: attendance.take or
            // attendance.edit_locked (Gate defined in AppServiceProvider).
            Route::middleware('school.ready')->group(function () {
                Route::livewire('attendance', AttendanceRegister::class)->middleware('can:take-attendance')->name('attendance.register');
                Route::livewire('attendance/today', AttendanceToday::class)
                    ->middleware('can:'.PermissionKey::AttendanceEditLocked->value)
                    ->name('attendance.today');
            });

            // Marks: subject teachers (grades.enter) and heads (grades.approve). Which classes each
            // may open is decided by TaskRules.
            Route::middleware(['can:enter-grades', 'school.ready'])->group(function () {
                Route::livewire('assessment', AssessmentMyClasses::class)->name('assessment.index');
                Route::livewire('assessment/progress', AssessmentProgress::class)
                    ->middleware('can:'.PermissionKey::GradesApprove->value)->name('assessment.progress');
                Route::livewire('assessment/{stream}/{subject}', AssessmentClassTasks::class)->name('assessment.tasks');
                Route::livewire('assessment/{stream}/{subject}/marks', AssessmentMarkSheet::class)->name('assessment.marks');
                Route::livewire('assessment/{stream}/{subject}/comments', AssessmentCommentSheet::class)->name('assessment.comments');
                Route::livewire('homework', HomeworkIndex::class)->name('homework.index');
                Route::get('homework/{homework}/file', HomeworkFileController::class)->whereNumber('homework')->name('homework.file');
                Route::livewire('results', ResultsClassResults::class)->name('results.index');
                Route::livewire('results/remarks', ResultsRemarks::class)->name('results.remarks');
                Route::get('results/report-cards/{reportCard}', ReportCardPdfController::class)->name('results.report-card');
                Route::livewire('results/report-cards', ResultsReportCards::class)
                    ->middleware('can:'.PermissionKey::GradesApprove->value)->name('results.report-cards');
            });

            // Fees: finance.view to look; changes need fees.manage (checked in each component).
            Route::middleware(['can:'.PermissionKey::FinanceView->value, 'school.ready'])->group(function () {
                Route::livewire('fees/items', FeeItems::class)->name('fees.items');
                Route::livewire('fees/structures', FeeStructures::class)->name('fees.structures');
                Route::livewire('fees/discounts', FeeDiscounts::class)->name('fees.discounts');
                Route::livewire('fees/instalment-plans', FeeInstalmentPlans::class)->name('fees.plans');
                Route::livewire('fees/billing', FeeBilling::class)->name('fees.billing');
                Route::livewire('fees/messages', FeeMessages::class)->name('fees.messages');

                // Finance reports (Sprint 9), each with Excel and PDF downloads.
                Route::livewire('reports/collections', ReportsCollections::class)->name('reports.collections');
                Route::livewire('reports/debtors', ReportsDebtors::class)->name('reports.debtors');
                Route::livewire('reports/billing', ReportsBilling::class)->name('reports.billing');
                Route::livewire('reports/paystack', ReportsPaystack::class)->name('reports.paystack');
                Route::get('reports/{report}/export', ReportExportController::class)->whereAlpha('report')->name('reports.export');
            });

            // Analytics (Sprint 13): whole-school figures for heads and proprietors. Fee pages also
            // need finance.view (checked on the page).
            Route::middleware(['can:'.PermissionKey::AnalyticsView->value, 'school.ready'])->group(function () {
                Route::livewire('analytics/attendance', AnalyticsAttendance::class)->name('analytics.attendance');
                Route::livewire('analytics/results', AnalyticsResults::class)->name('analytics.results');
                Route::livewire('analytics/people', AnalyticsPeople::class)->name('analytics.people');
                Route::get('analytics/term.pdf', [AnalyticsExportController::class, 'glance'])->name('analytics.glance');
                Route::get('analytics/{page}/export', [AnalyticsExportController::class, 'page'])->whereIn('page', ['attendance', 'fees', 'results', 'people'])->name('analytics.export');
                Route::livewire('analytics/fees', AnalyticsFees::class)->middleware('can:view-fee-analytics')->name('analytics.fees');
            });

            // Announcements to parents. Who may send to whom: AnnouncementRules.
            Route::livewire('announcements', AnnouncementsIndex::class)
                ->middleware(['can:'.PermissionKey::AnnouncementsSend->value, 'school.ready'])
                ->name('announcements.index');
            Route::middleware(['can:'.PermissionKey::AnnouncementsSend->value, 'school.ready'])->group(function () {
                Route::livewire('documents', AnnouncementDocuments::class)->name('documents.index');
                Route::livewire('permission-slips', PermissionSlipsScreen::class)->name('slips.index');
                Route::get('documents/{document}/file', SchoolDocumentFileController::class)->whereNumber('document')->name('documents.file');
            });

            // Messages with parents (Sprint 7). Who may chat with whom: ChatRules.
            Route::livewire('messages', ChatInbox::class)
                ->middleware(['can:'.PermissionKey::MessagesParents->value, 'school.ready'])
                ->name('messages.index');
            Route::get('messages/attachments/{message}', ChatAttachmentController::class)->whereNumber('message')
                ->middleware(['can:'.PermissionKey::MessagesParents->value, 'school.ready'])
                ->name('messages.attachment');
            // Boarding (Sprint 8): houses, dormitories, beds (boarding.manage).
            Route::livewire('boarding', BoardingHouses::class)
                ->middleware(['can:'.PermissionKey::BoardingManage->value, 'school.ready'])->name('boarding.houses');
            Route::livewire('boarding/exeats', BoardingExeats::class)
                ->middleware(['can:'.PermissionKey::ExeatApprove->value, 'school.ready'])->name('boarding.exeats');

            // Pickup (Sprint 8): the handover screen (pickup.release; who sees which classes:
            // HandoverRules) and restrictions (heads and administrators only).
            Route::middleware(['can:'.PermissionKey::PickupRelease->value, 'school.ready'])->group(function () {
                Route::livewire('pickup', PickupHandover::class)->name('pickup.handover');
                Route::get('pickup/photos/{kind}/{id}', PickupPhotoController::class)->whereIn('kind', ['person', 'substitute', 'restriction'])->whereNumber('id')->name('pickup.photo');
            });
            Route::livewire('pickup/restrictions', PickupRestrictions::class)
                ->middleware(['can:'.PermissionKey::PickupRestrict->value, 'school.ready'])->name('pickup.restrictions');

            // Safeguarding review of conversations (heads and administrators): ReviewChatThread.
            Route::middleware(['can:'.PermissionKey::AuditView->value, 'school.ready'])->group(function () {
                Route::livewire('messages/review', ChatReview::class)->name('messages.review');
                Route::get('messages/review/attachments/{message}', ChatReviewAttachmentController::class)->whereNumber('message')->name('messages.review.attachment');
            });
            Route::post('push-subscriptions', [StaffPushSubscriptionController::class, 'store'])
                ->middleware('can:'.PermissionKey::MessagesParents->value)->name('push.store');
            Route::delete('push-subscriptions', [StaffPushSubscriptionController::class, 'destroy'])
                ->middleware('can:'.PermissionKey::MessagesParents->value)->name('push.destroy');

            // Payments and receipts: finance.view or payments.record (Gate in AppServiceProvider).
            Route::middleware(['can:view-payments', 'school.ready'])->group(function () {
                Route::livewire('fees/payments', FeePayments::class)->name('fees.payments');
                Route::get('receipts/{payment}/pdf', ReceiptController::class)->name('receipts.pdf');
                Route::get('students/{student}/statement/pdf', StatementPdfController::class)->name('students.statement.pdf');
                Route::get('payments/{payment}/proof', PaymentProofController::class)->name('payments.proof');
            });

            Route::middleware('can:'.PermissionKey::StaffManage->value)->group(function () {
                Route::livewire('staff', StaffIndex::class)->name('staff.index');
                Route::livewire('staff/teaching-assignments', StaffTeachingAssignments::class)->name('staff.assignments');
            });

            Route::middleware('can:'.PermissionKey::SettingsManage->value)->group(function () {
                Route::livewire('setup', SetupWizard::class)->name('setup');
                Route::livewire('settings/messages', ChatSettingsScreen::class)->name('settings.messages');
                Route::livewire('settings/school', SchoolProfile::class)->name('school.profile');
                Route::livewire('settings/academic-years', AcademicYears::class)->name('academic-years.index');
                Route::livewire('settings/academic-years/create', CreateAcademicYear::class)->name('academic-years.create');
                Route::livewire('settings/calendar', CalendarIndex::class)->name('calendar.index');
                Route::livewire('pta-meetings', MeetingsIndex::class)->name('meetings.index');
                Route::livewire('settings/bell-schedules', BellSchedules::class)->name('timetable.bell-schedules');
                Route::livewire('settings/periods-a-week', PeriodTargets::class)->name('timetable.targets');
                Route::livewire('timetable/build', TimetableBuilder::class)->name('timetable.build');
                Route::livewire('settings/classes', ClassesIndex::class)->name('classes.index');
                Route::livewire('settings/class-subjects', ClassSubjects::class)->name('class-subjects.index');
                Route::livewire('settings/subjects', SubjectsIndex::class)->name('subjects.index');
                Route::livewire('settings/programmes', SubjectsProgrammes::class)->name('programmes.index');
                Route::livewire('settings/assessment', AssessmentSchemes::class)->name('assessment.schemes');
                Route::livewire('settings/grading', GradingScales::class)->name('grading.scales');
            });
        });

        require __DIR__.'/settings.php';
    });

// Bare domain: public landing page (no school).
Route::domain(config('app.base_domain'))->group(function () {
    Route::view('/', 'welcome')->name('home');

    // One webhook for every school; the school is found from our own transaction reference.
    Route::post('webhooks/paystack', PaystackWebhookController::class)->name('webhooks.paystack');
});
