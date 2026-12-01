<?php

namespace App\Enums;

/**
 * Where an application stands (online admissions). Submitted → invited (interview or test) →
 * offered, waiting list or declined → the parent accepts → admitted. A parent may withdraw
 * at any point before admission.
 */
enum ApplicationStatus: string
{
    case Submitted = 'submitted';
    case Invited = 'invited';
    case Offered = 'offered';
    case Waitlisted = 'waitlisted';
    case Declined = 'declined';
    case Accepted = 'accepted';
    case Withdrawn = 'withdrawn';
    case Admitted = 'admitted';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Received',
            self::Invited => 'Invited',
            self::Offered => 'Offered a place',
            self::Waitlisted => 'On the waiting list',
            self::Declined => 'Not offered a place',
            self::Accepted => 'Place accepted',
            self::Withdrawn => 'Withdrawn',
            self::Admitted => 'Admitted',
        };
    }

    /**
     * Finished: nothing more happens to it.
     */
    public function isClosed(): bool
    {
        return in_array($this, [self::Declined, self::Withdrawn, self::Admitted], true);
    }
}
