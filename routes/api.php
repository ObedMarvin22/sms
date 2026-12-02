<?php

use App\Enums\PermissionKey;
use App\Http\Controllers\Api\V1\AbsenceReportsController;
use App\Http\Controllers\Api\V1\AnnouncementsController;
use App\Http\Controllers\Api\V1\BusController;
use App\Http\Controllers\Api\V1\CalendarController;
use App\Http\Controllers\Api\V1\ChatController;
use App\Http\Controllers\Api\V1\ChildAttendanceController;
use App\Http\Controllers\Api\V1\ChildDocumentsController;
use App\Http\Controllers\Api\V1\ChildFeesController;
use App\Http\Controllers\Api\V1\ChildHomeworkController;
use App\Http\Controllers\Api\V1\ChildPaymentController;
use App\Http\Controllers\Api\V1\ChildrenController;
use App\Http\Controllers\Api\V1\ChildReportCardsController;
use App\Http\Controllers\Api\V1\ChildTimetableController;
use App\Http\Controllers\Api\V1\DetailsController;
use App\Http\Controllers\Api\V1\ExeatsController;
use App\Http\Controllers\Api\V1\FamilyPaymentController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MeetingsController;
use App\Http\Controllers\Api\V1\NotificationsController;
use App\Http\Controllers\Api\V1\OneTimePickupsController;
use App\Http\Controllers\Api\V1\ParentAuthController;
use App\Http\Controllers\Api\V1\PermissionSlipsController;
use App\Http\Controllers\Api\V1\PickupPersonsController;
use App\Http\Controllers\Api\V1\PushSubscriptionsController;
use App\Http\Controllers\Api\V1\SchoolDocumentsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Every API route runs inside a school: {school}.APP_BASE_DOMAIN/api/...
Route::domain('{school}.'.config('app.base_domain'))
    ->middleware(['school', 'school.member'])
    ->group(function () {
        Route::get('/user', function (Request $request) {
            return $request->user();
        })->middleware('auth:sanctum');

        // The parent app (SPEC section 5). Limits: AppServiceProvider::configureRateLimiting().
        Route::prefix('v1')->name('api.v1.')->group(function () {
            Route::post('auth/otp', [ParentAuthController::class, 'requestCode'])
                ->middleware('throttle:parent-otp')->name('auth.otp');
            Route::post('auth/set-password', [ParentAuthController::class, 'setPassword'])
                ->middleware('throttle:parent-code')->name('auth.set-password');
            Route::post('auth/login', [ParentAuthController::class, 'login'])
                ->middleware('throttle:parent-login')->name('auth.login');

            // portal.children: the Parent role's permission, so a school can switch the app off.
            Route::middleware(['auth:sanctum', 'parent', 'can:'.PermissionKey::PortalChildren->value])->group(function () {
                Route::post('auth/logout', [ParentAuthController::class, 'logout'])->name('auth.logout');
                Route::get('me', MeController::class)->name('me');

                // {student} is only ever looked up through the guardian's links (FindParentChild).
                Route::get('children', [ChildrenController::class, 'index'])->name('children.index');
                Route::get('children/{student}', [ChildrenController::class, 'show'])->whereNumber('student')->name('children.show');
                Route::get('children/{student}/attendance', ChildAttendanceController::class)->whereNumber('student')->name('children.attendance');
                Route::get('children/{student}/bills', [ChildFeesController::class, 'bills'])->whereNumber('student')->name('children.bills');
                Route::get('children/{student}/statement', [ChildFeesController::class, 'statement'])->whereNumber('student')->name('children.statement');
                Route::get('children/{student}/statement.pdf', [ChildDocumentsController::class, 'statement'])->whereNumber('student')->name('children.statement.pdf');
                Route::get('children/{student}/receipts/{payment}.pdf', [ChildDocumentsController::class, 'receipt'])->whereNumber(['student', 'payment'])->name('children.receipt.pdf');
                Route::get('children/{student}/homework', [ChildHomeworkController::class, 'index'])->whereNumber('student')->name('children.homework');
                Route::get('children/{student}/timetable', ChildTimetableController::class)->whereNumber('student')->name('children.timetable');
                Route::get('children/{student}/homework/{homework}/file', [ChildHomeworkController::class, 'attachment'])->whereNumber(['student', 'homework'])->name('children.homework.file');
                Route::get('children/{student}/report-cards', [ChildReportCardsController::class, 'index'])->whereNumber('student')->name('children.report-cards');
                Route::get('children/{student}/report-cards/{reportCard}.pdf', [ChildReportCardsController::class, 'pdf'])->whereNumber(['student', 'reportCard'])->name('children.report-card.pdf');
                Route::post('children/{student}/payments', ChildPaymentController::class)->whereNumber('student')
                    ->middleware('throttle:parent-payment')->name('children.payments');
                // One payment for several children (Parent app 2).
                Route::post('payments', FamilyPaymentController::class)->middleware('throttle:parent-payment')->name('payments.family');

                // Chat with the child's teachers (Sprint 7). Threads are found through the guardian.
                Route::get('children/{student}/teachers', [ChatController::class, 'teachers'])->whereNumber('student')->name('children.teachers');
                Route::post('children/{student}/teachers/{staff}/thread', [ChatController::class, 'open'])->whereNumber(['student', 'staff'])->name('children.teachers.thread');
                Route::get('messages', [ChatController::class, 'index'])->name('messages.index');
                Route::get('messages/{thread}', [ChatController::class, 'show'])->whereNumber('thread')->name('messages.show');
                Route::get('messages/{thread}/attachments/{message}', [ChatController::class, 'attachment'])->whereNumber(['thread', 'message'])->name('messages.attachment');
                Route::post('messages/{thread}/report', [ChatController::class, 'report'])->whereNumber('thread')
                    ->middleware('throttle:parent-chat')->name('messages.report');
                Route::post('messages/{thread}', [ChatController::class, 'send'])->whereNumber('thread')
                    ->middleware('throttle:parent-chat')->name('messages.send');

                // The school calendar, and .ics files to add it to the phone (Parent app 2).
                Route::get('calendar', [CalendarController::class, 'index'])->name('calendar.index');
                Route::get('calendar.ics', [CalendarController::class, 'ics'])->name('calendar.ics');
                Route::get('calendar/{event}.ics', [CalendarController::class, 'ics'])->whereNumber('event')->name('calendar.event.ics');

                // Telling the school a child will be away (Parent app 2).
                Route::get('absence-reports', [AbsenceReportsController::class, 'index'])->name('absence-reports.index');
                Route::post('absence-reports', [AbsenceReportsController::class, 'store'])->middleware('throttle:parent-chat')->name('absence-reports.store');
                Route::delete('absence-reports/{report}', [AbsenceReportsController::class, 'destroy'])->whereNumber('report')->name('absence-reports.destroy');

                // PTA meetings: booking a time with each child's teachers (Sprint 12).
                Route::get('meetings', [MeetingsController::class, 'index'])->name('meetings.index');
                Route::post('meetings/{meeting}/bookings', [MeetingsController::class, 'store'])->whereNumber('meeting')->middleware('throttle:parent-chat')->name('meetings.book');
                Route::patch('meeting-bookings/{booking}', [MeetingsController::class, 'update'])->whereNumber('booking')->middleware('throttle:parent-chat')->name('meetings.move');
                Route::delete('meeting-bookings/{booking}', [MeetingsController::class, 'destroy'])->whereNumber('booking')->name('meetings.cancel');

                Route::get('announcements', [AnnouncementsController::class, 'index'])->name('announcements.index');
                Route::get('announcements/{announcement}', [AnnouncementsController::class, 'show'])->whereNumber('announcement')->name('announcements.show');

                // Who may collect the children (Sprint 8). SMS-sending calls share a tight limit.
                Route::get('pickup-persons', [PickupPersonsController::class, 'index'])->name('pickup.index');
                Route::post('pickup-persons', [PickupPersonsController::class, 'store'])->middleware('throttle:parent-pickup')->name('pickup.store');
                Route::post('pickup-persons/{person}/confirm', [PickupPersonsController::class, 'confirm'])->whereNumber('person')->middleware('throttle:parent-pickup')->name('pickup.confirm');
                Route::post('pickup-persons/{person}/resend-code', [PickupPersonsController::class, 'resendCode'])->whereNumber('person')->middleware('throttle:parent-pickup')->name('pickup.resend-code');
                Route::post('pickup-persons/{person}/resend-pin', [PickupPersonsController::class, 'resendPin'])->whereNumber('person')->middleware('throttle:parent-pickup')->name('pickup.resend-pin');
                Route::delete('pickup-persons/{person}', [PickupPersonsController::class, 'destroy'])->whereNumber('person')->name('pickup.destroy');
                Route::get('pickup-persons/{person}/photo', [PickupPersonsController::class, 'photo'])->whereNumber('person')->name('pickup.photo');

                Route::get('substitutes', [OneTimePickupsController::class, 'index'])->name('substitutes.index');
                Route::post('substitutes', [OneTimePickupsController::class, 'store'])->middleware('throttle:parent-pickup')->name('substitutes.store');
                Route::delete('substitutes/{substitute}', [OneTimePickupsController::class, 'destroy'])->whereNumber('substitute')->name('substitutes.destroy');

                // Exeats for boarders (Sprint 8).
                Route::get('exeats', [ExeatsController::class, 'index'])->name('exeats.index');
                Route::post('exeats', [ExeatsController::class, 'store'])->middleware('throttle:parent-pickup')->name('exeats.store');
                Route::delete('exeats/{exeat}', [ExeatsController::class, 'destroy'])->whereNumber('exeat')->name('exeats.destroy');

                // The school bus (Sprint 16): each child's route and today's trips, and "not today".
                Route::get('bus', [BusController::class, 'index'])->name('bus.index');
                Route::post('bus-absences', [BusController::class, 'store'])->middleware('throttle:parent-pickup')->name('bus.absences.store');
                Route::delete('bus-absences/{absence}', [BusController::class, 'destroy'])->whereNumber('absence')->name('bus.absences.destroy');

                // Web push on this phone (Sprint 7): the browser's push subscription.
                Route::post('push-subscriptions', [PushSubscriptionsController::class, 'store'])->name('push.store');
                Route::delete('push-subscriptions', [PushSubscriptionsController::class, 'destroy'])->name('push.destroy');

                Route::get('documents', [SchoolDocumentsController::class, 'index'])->name('documents.index');
                Route::get('slips', [PermissionSlipsController::class, 'index'])->name('slips.index');
                Route::get('details', [DetailsController::class, 'show'])->name('details.show');
                Route::post('details', [DetailsController::class, 'store'])->middleware('throttle:parent-pickup')->name('details.store');
                Route::post('slips/{slip}/answer', [PermissionSlipsController::class, 'answer'])->whereNumber('slip')->name('slips.answer');
                Route::get('documents/{document}/file', [SchoolDocumentsController::class, 'file'])->whereNumber('document')->name('documents.file');

                Route::get('notifications', [NotificationsController::class, 'index'])->name('notifications.index');
                Route::post('notifications/read-all', [NotificationsController::class, 'readAll'])->name('notifications.read-all');
                Route::post('notifications/{notification}/read', [NotificationsController::class, 'read'])->name('notifications.read');
            });
        });
    });
