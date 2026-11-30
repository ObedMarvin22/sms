<?php

namespace App\Actions\Chat;

use App\Models\Staff;
use App\Support\Chat\QuietHours;

/**
 * A teacher's own quiet hours (no chat push or email), or with null, back to the school's.
 */
class SetQuietHours
{
    /**
     * @param  array<string, mixed>|null  $input  start, end (HH:MM) and weekends
     */
    public function handle(Staff $staff, ?array $input): Staff
    {
        $staff->forceFill(['chat_quiet_hours' => $input === null ? null : QuietHours::validate($input)])->save();

        return $staff;
    }
}
