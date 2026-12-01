<?php

namespace App\Actions\Admissions;

use App\Enums\ApplicationStatus as S;
use App\Models\AdmissionApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The parent's answers on their tracking page (online admissions, step 5): accept or decline
 * an offered place, or withdraw the application before the child is admitted. The page has
 * already checked the private key. Logged with no staff member as the one who did it.
 */
class RespondToApplication
{
    public function accept(AdmissionApplication $application): AdmissionApplication
    {
        return $this->move($application, [S::Offered], S::Accepted, 'offer accepted', 'Only an offered place can be accepted.');
    }

    public function decline(AdmissionApplication $application): AdmissionApplication
    {
        return $this->move($application, [S::Offered], S::Withdrawn, 'offer declined by the parent', 'Only an offered place can be declined.');
    }

    public function withdraw(AdmissionApplication $application): AdmissionApplication
    {
        return $this->move($application, [S::Submitted, S::Invited, S::Waitlisted, S::Offered, S::Accepted], S::Withdrawn,
            'withdrawn by the parent', 'This application can no longer be withdrawn.');
    }

    /**
     * @param  list<S>  $from
     */
    private function move(AdmissionApplication $application, array $from, S $to, string $what, string $refusal): AdmissionApplication
    {
        return DB::transaction(function () use ($application, $from, $to, $what, $refusal): AdmissionApplication {
            $application = AdmissionApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if (! in_array($application->status, $from, true)) {
                throw ValidationException::withMessages(['status' => $refusal]);
            }
            $old = $application->status;
            $application->forceFill(['status' => $to, 'status_changed_at' => now(), 'status_changed_by' => null])->save();
            activity('admissions')->performedOn($application)->event('parent_responded')
                ->withProperties(['from' => $old->value, 'to' => $to->value])->log($what);

            return $application;
        });
    }
}
