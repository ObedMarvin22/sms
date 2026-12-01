<?php

namespace App\Actions\Analytics;

use App\Enums\PermissionKey;
use App\Models\School;
use App\Models\User;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Settings\SchoolSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * The attendance below which the dashboards flag a pupil as persistently absent (Sprint 13,
 * Obed's choice E; 90% by default). Staff who manage settings change it; logged.
 */
class SetAbsenceThreshold
{
    public function handle(User $by, School $school, string $percent): int
    {
        if (! $by->can(PermissionKey::SettingsManage->value)) {
            throw new AuthorizationException('Only staff who manage settings can change this.');
        }
        $value = trim($percent);
        if (preg_match('/^\d{2}$/', $value) !== 1 || (int) $value < 50 || (int) $value > 99) {
            throw ValidationException::withMessages(['threshold' => 'Enter a whole percentage from 50 to 99.']);
        }
        $old = (int) SchoolSettings::for($school)->get('persistent_absence_below');
        $school->settings = [...($school->settings ?? []), 'persistent_absence_below' => (int) $value];
        $school->save();
        activity('schools')->performedOn($school)->causedBy($by)->event('absence_threshold_set')
            ->withProperties(['old' => $old, 'new' => (int) $value])->log('persistent absence threshold changed');
        AnalyticsCache::flush($school->id);

        return (int) $value;
    }
}
