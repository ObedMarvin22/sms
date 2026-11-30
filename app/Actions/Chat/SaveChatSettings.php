<?php

namespace App\Actions\Chat;

use App\Models\School;
use App\Support\Chat\QuietHours;
use Illuminate\Validation\ValidationException;

/**
 * The school's chat settings (Settings → Messages): the reply time shown to parents, teachers'
 * default quiet hours, and how long an urgent message may stay unread before the SMS. Logged.
 */
class SaveChatSettings
{
    /**
     * @param  array{response_expectation?: string, quiet?: array<string, mixed>, urgent_minutes?: int|string}  $input
     */
    public function handle(School $school, array $input): School
    {
        $expectation = trim((string) ($input['response_expectation'] ?? ''));
        if (mb_strlen($expectation) > 200) {
            throw ValidationException::withMessages(['response_expectation' => 'Keep it under 200 characters.']);
        }

        $quiet = QuietHours::validate($input['quiet'] ?? []);

        $minutes = filter_var($input['urgent_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($minutes === false || $minutes < 5 || $minutes > 1440) {
            throw ValidationException::withMessages(['urgent_minutes' => 'Use a whole number of minutes from 5 to 1,440 (24 hours).']);
        }

        $values = [
            'chat_response_expectation' => $expectation,
            'chat_quiet_hours' => $quiet,
            'chat_urgent_sms_minutes' => $minutes,
        ];
        $school->settings = [...($school->settings ?? []), ...$values];
        $school->save();

        activity('chat')->performedOn($school)->event('chat_settings_saved')->withProperties($values)->log('chat settings saved');

        return $school;
    }
}
