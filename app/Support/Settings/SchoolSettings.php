<?php

namespace App\Support\Settings;

use App\Enums\AcademicPeriodType;
use App\Models\School;

/**
 * Typed access to schools.settings (JSON) with defaults.
 *
 * Each feature adds its keys here when it is built, with a default, so a school that never
 * saved a value still behaves sensibly. Unknown keys in the JSON are kept untouched.
 */
final class SchoolSettings
{
    /** @var array<string, mixed> */
    public const DEFAULTS = [
        // Terms (3 per year) or semesters (2). Fixed once the school has an academic year.
        'academic_period' => 'term',
        // ISO date-time when the setup wizard was first completed (null until then).
        'setup_completed_at' => null,
        // Daily registers lock at this time (HH:MM); see App\Actions\Attendance\AttendanceRules.
        'attendance_lock_time' => '10:00',
        // Takes boarders: shows boarding fee structures and the residence switch (App\Actions\Fees).
        'offers_boarding' => false,
        // Who pays Paystack's charge: "school" (absorbs it) or "parent" (amount grossed up).
        'paystack_charge_payer' => 'school',
        // SmsEvent values that also go by SMS (none until the school chooses), and when to warn.
        'sms_events' => [],
        'sms_low_credit_threshold' => 100,
        // Show class and subject positions (1st, 2nd…) on results and report cards (Sprint 6).
        'show_positions' => false,
        // Shown to parents above their conversations with teachers (Sprint 7); empty shows nothing.
        'chat_response_expectation' => 'Teachers usually reply within 2 school days.',
        // Teachers get no chat push or email in these hours (each may set their own): QuietHours.
        'chat_quiet_hours' => ['start' => '18:00', 'end' => '07:00', 'weekends' => true],
        // An urgent teacher message not read in this many minutes sends the parent one SMS.
        'chat_urgent_sms_minutes' => 30,
        // Same-day substitute pickups must be named before this time (RegisterSubstitute).
        'pickup_substitute_cutoff' => '13:00',
        // Dashboards flag a pupil whose attendance this term is below this percentage (Sprint 13).
        'persistent_absence_below' => 90,
        // Staff who sign in after this time (HH:MM) are late (Sprint 14).
        'staff_late_after' => '07:30',
    ];

    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(private array $values) {}

    public static function for(School $school): self
    {
        return new self(array_replace(self::DEFAULTS, $school->settings ?? []));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    public function academicPeriod(): AcademicPeriodType
    {
        return AcademicPeriodType::tryFrom((string) $this->get('academic_period')) ?? AcademicPeriodType::Term;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }
}
