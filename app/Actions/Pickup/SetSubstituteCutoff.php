<?php

namespace App\Actions\Pickup;

use App\Models\School;
use Illuminate\Validation\ValidationException;

/**
 * The time by which parents must name a same-day substitute (default 13:00). Logged.
 */
class SetSubstituteCutoff
{
    public function handle(School $school, string $time): School
    {
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            throw ValidationException::withMessages(['cutoff' => 'Use a time such as 13:00.']);
        }

        $school->settings = [...($school->settings ?? []), 'pickup_substitute_cutoff' => $time];
        $school->save();

        activity('pickup')->performedOn($school)->event('substitute_cutoff_set')
            ->withProperties(['pickup_substitute_cutoff' => $time])->log("substitutes must be named before {$time}");

        return $school;
    }
}
