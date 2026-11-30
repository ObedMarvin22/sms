<?php

namespace App\Support\Chat;

use App\Models\School;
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
}
