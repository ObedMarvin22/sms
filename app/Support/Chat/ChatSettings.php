<?php

namespace App\Support\Chat;

use App\Models\School;
use App\Models\Staff;
use App\Support\Settings\SchoolSettings;

/**
 * A school's chat settings (keys in SchoolSettings::DEFAULTS), typed.
 */
final class ChatSettings
{
    private function __construct(private SchoolSettings $settings) {}

    public static function for(School $school): self
    {
        return new self(SchoolSettings::for($school));
    }

    /**
     * Shown to parents above every conversation; empty means show nothing.
     */
    public function responseExpectation(): string
    {
        return trim((string) $this->settings->get('chat_response_expectation', ''));
    }

    /**
     * The school's quiet hours for teachers.
     */
    public function quietHours(): QuietHours
    {
        $value = $this->settings->get('chat_quiet_hours');

        return QuietHours::from(is_array($value) ? $value : null);
    }

    /**
     * A teacher's own quiet hours, or the school's.
     */
    public function quietHoursFor(Staff $staff): QuietHours
    {
        return $staff->chat_quiet_hours === null ? $this->quietHours() : QuietHours::from($staff->chat_quiet_hours);
    }

    /**
     * Minutes an urgent message may stay unread before the parent gets an SMS (5 to 1440).
     */
    public function urgentSmsMinutes(): int
    {
        return max(5, min(1440, (int) $this->settings->get('chat_urgent_sms_minutes', 30)));
    }
}
