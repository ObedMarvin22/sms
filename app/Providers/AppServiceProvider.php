<?php

namespace App\Providers;

use App\Actions\Timetable\TimetableAccess;
use App\Enums\PermissionKey;
use App\Exceptions\SchoolIsReadOnly;
use App\Http\Middleware\EnforceSaasReadOnly;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserBelongsToSchool;
use App\Http\Middleware\IdentifySchool;
use App\Listeners\LogRoleChanges;
use App\Models\AbsenceReport;
use App\Models\AdmissionApplication;
use App\Models\AttendanceRecord;
use App\Models\Bill;
use App\Models\Enrolment;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\Student;
use App\Models\TermResult;
use App\Models\User;
use App\Services\Paystack\PaystackClient;
use App\Services\Sms\ArkeselSmsGateway;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Navigation\StaffNavigation;
use App\Support\Phone;
use App\Support\Saas\ReadOnlyGuard;
use App\Support\Tenancy\CurrentSchool;
use App\Support\Tenancy\ReservedSubdomains;
use App\Support\Tenancy\SchoolUserProvider;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;
use Livewire\Livewire;
use Spatie\Permission\Events\PermissionAttachedEvent;
use Spatie\Permission\Events\PermissionDetachedEvent;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Throwable;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One holder per request or queued job; Laravel resets scoped instances between them.
        $this->app->scoped(CurrentSchool::class);
        // Off at the start of every request and job; EnforceSaasReadOnly switches it on.
        $this->app->scoped(ReadOnlyGuard::class);
        // Remembers which schools' dashboard figures were dropped in this request (once each).
        $this->app->scoped(AnalyticsCache::class);

        $this->app->bind(StaffNavigation::class, fn () => StaffNavigation::default());

        // Keys come from config/services.php (.env); tests replace the HTTP calls with Http::fake().
        $this->app->bind(PaystackClient::class, fn () => PaystackClient::fromConfig());

        // "log" unless SMS_DRIVER=arkesel (production only, set by Obed).
        $this->app->bind(SmsGateway::class, fn () => config('sms.driver') === 'arkesel'
            ? ArkeselSmsGateway::fromConfig()
            : new LogSmsGateway);

        // {school} never matches a reserved subdomain (e.g. "admin" is the console). Set here in
        // register(), before Fortify's provider boots and adds its {school}.domain routes.
        $reserved = implode('|', array_map(preg_quote(...), ReservedSubdomains::ALL));
        $this->app->make(Router::class)->pattern('school', "(?!(?:{$reserved})\\.)[a-z0-9-]+");
    }

    /**
     * Bootstrap any application services.
     */
    /**
     * Dashboard figures (Sprint 13) are cached for ten minutes; a change to the data they are
     * built from drops that school's figures at once, so a head never sees a stale total.
     */
    private function flushAnalyticsOnChange(): void
    {
        $models = [
            Payment::class, Bill::class, LedgerEntry::class, AttendanceRecord::class, AbsenceReport::class, Enrolment::class, Student::class,
            TermResult::class, AdmissionApplication::class, PtaBooking::class, PtaMeeting::class,
        ];
        foreach ($models as $model) {
            $flush = fn (Model $row) => AnalyticsCache::flush($row->getAttribute('school_id'));
            $model::saved($flush);
            $model::deleted($flush);
        }
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->flushAnalyticsOnChange();

        // Livewire updates post to its own endpoint; re-run these there using the
        // original page's route, so components always have the current school and user.
        Livewire::addPersistentMiddleware([IdentifySchool::class, EnsureUserBelongsToSchool::class, EnsureTwoFactorEnabled::class, EnforceSaasReadOnly::class]);

        // Read-only schools (Pilot preparation step 4): every write to a school-owned table is
        // checked; on a Livewire screen a refused save becomes a message, not an error page.
        DB::beforeExecuting(fn (string $query) => $this->app->make(ReadOnlyGuard::class)->check($query));
        on('exception', function (mixed $component, Throwable $e, Closure $stopPropagation): void {
            if ($e instanceof SchoolIsReadOnly && $component instanceof Component) {
                $component->dispatch('toast-show', duration: 8000, slots: ['text' => $e->userMessage()], dataset: ['variant' => 'danger']);
                $stopPropagation();
            }
        });

        // Audit trail for role assignments and permission grants.
        Event::listen(RoleAttachedEvent::class, [LogRoleChanges::class, 'roleAttached']);
        Event::listen(RoleDetachedEvent::class, [LogRoleChanges::class, 'roleDetached']);
        Event::listen(PermissionAttachedEvent::class, [LogRoleChanges::class, 'permissionAttached']);
        Event::listen(PermissionDetachedEvent::class, [LogRoleChanges::class, 'permissionDetached']);

        // Console: only super admins create schools.
        Gate::define('create-schools', fn (User $user): bool => $user->platform_role?->canCreateSchools() ?? false);

        // Console billing: every Orange Tree user may look; super admins issue, record and void.
        Gate::define('view-billing', fn (User $user): bool => $user->school_id === null && $user->platform_role !== null);
        Gate::define('manage-billing', fn (User $user): bool => $user->platform_role?->canCreateSchools() ?? false);

        // The register screen: class teachers (attendance.take) and heads/administrators
        // (attendance.edit_locked). Which streams each may open is decided by AttendanceRules.
        Gate::define('take-attendance', fn (User $user): bool => $user->can(PermissionKey::AttendanceTake->value)
            || $user->can(PermissionKey::AttendanceEditLocked->value));

        // Marks: subject teachers (grades.enter) and heads (grades.approve).
        // Applications (Sprint 11): admissions staff decide; staff who record payments open one
        // to mark the application fee paid at the office.
        Gate::define('view-applications', fn (User $user): bool => $user->can(PermissionKey::AdmissionsManage->value)
            || $user->can(PermissionKey::PaymentsRecord->value));

        // Staff files (Sprint 14): staff see their own; HR and staff managers see others'.
        // Which file and which parts of it: StaffFileAccess, checked on the page.
        Gate::define('view-staff-files', fn (User $user): bool => $user->can(PermissionKey::HrManage->value)
            || $user->can(PermissionKey::StaffManage->value) || TimetableAccess::staffFor($user) !== null);

        // Bus trips (Sprint 16): attendants and drivers mark their own route; the office marks any.
        Gate::define('ride-bus', fn (User $user): bool => $user->can(PermissionKey::TransportBoard->value)
            || $user->can(PermissionKey::TransportManage->value));

        // Payroll (Sprint 15): those who prepare it and those who approve it.
        Gate::define('view-payroll', fn (User $user): bool => $user->can(PermissionKey::PayrollManage->value)
            || $user->can(PermissionKey::PayrollApprove->value));

        // Payslips (Sprint 15): payroll staff, and anyone working here (for their own).
        Gate::define('view-payslips', fn (User $user): bool => $user->can('view-payroll') || TimetableAccess::staffFor($user) !== null);

        // Staff leave (Sprint 14): those who decide it and those who manage HR.
        Gate::define('manage-leave', fn (User $user): bool => $user->can(PermissionKey::LeaveApprove->value)
            || $user->can(PermissionKey::HrManage->value));

        // Fee analytics (Sprint 13): whole-school figures and money, so both permissions.
        Gate::define('view-fee-analytics', fn (User $user): bool => $user->can(PermissionKey::AnalyticsView->value)
            && $user->can(PermissionKey::FinanceView->value));

        // The timetable (Sprint 10): every active member of staff sees their own; staff who
        // manage settings build it.
        Gate::define('view-timetable', fn (User $user): bool => $user->can(PermissionKey::SettingsManage->value)
            || TimetableAccess::staffFor($user) !== null);

        Gate::define('enter-grades', fn (User $user): bool => $user->can(PermissionKey::GradesEnter->value)
            || $user->can(PermissionKey::GradesApprove->value));

        // Payments and receipts: staff who look at finances, and staff who record payments
        // (an accounts clerk may record without seeing every report).
        Gate::define('view-payments', fn (User $user): bool => $user->can(PermissionKey::FinanceView->value)
            || $user->can(PermissionKey::PaymentsRecord->value));

        // config/auth.php: users are only ever found within the current school.
        Auth::provider('school_eloquent', fn (Application $app, array $config) => new SchoolUserProvider(
            $app->make(Hasher::class),
            $config['model'],
        ));
    }

    /**
     * Parent app sign-in (SPEC section 14: rate limits on login and OTP). Keys include the host,
     * so each school counts separately, and the phone as typed is normalised first.
     */
    protected function configureRateLimiting(): void
    {
        $phone = fn (Request $request): string => $request->getHost().'|'.(Phone::normalise($request->string('phone')->toString()) ?? $request->string('phone')->toString());

        // Texts cost the school credit: 3 per phone per 10 minutes, 10 per IP an hour.
        RateLimiter::for('parent-otp', fn (Request $request) => [
            Limit::perMinutes(10, 3)->by('otp-phone|'.$phone($request)),
            Limit::perHour(10)->by('otp-ip|'.$request->ip()),
        ]);

        // Each code allows 5 wrong tries; this stops guessing across many codes.
        RateLimiter::for('parent-code', fn (Request $request) => [
            Limit::perMinute(5)->by('code-phone|'.$phone($request)),
            Limit::perMinute(20)->by('code-ip|'.$request->ip()),
        ]);

        // Each payment start calls Paystack and stores an attempt.
        RateLimiter::for('parent-payment', fn (Request $request) => Limit::perMinute(10)->by('pay|'.$request->user()?->getAuthIdentifier()));

        // Pickup changes send SMS (codes and PINs): a few a minute per parent.
        RateLimiter::for('parent-pickup', fn (Request $request) => Limit::perMinute(5)->by('pickup|'.$request->user()?->getAuthIdentifier()));

        // Chat messages: plenty for a conversation, too few to flood a teacher.
        RateLimiter::for('parent-chat', fn (Request $request) => Limit::perMinute(20)->by('chat|'.$request->user()?->getAuthIdentifier()));

        RateLimiter::for('parent-login', fn (Request $request) => [
            Limit::perMinute(5)->by('login|'.$phone($request).'|'.$request->ip()),
            Limit::perMinute(30)->by('login-ip|'.$request->ip()),
        ]);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
