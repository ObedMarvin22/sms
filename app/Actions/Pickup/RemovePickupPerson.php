<?php

namespace App\Actions\Pickup;

use App\Enums\PickupPersonStatus;
use App\Models\Guardian;
use App\Models\PickupPerson;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Removes a pickup person at once (SPEC section 11). Any guardian with full access to one of
 * their children may: safety comes first. The record stays; every guardian is told. Logged.
 */
class RemovePickupPerson
{
    public function __construct(private ConfirmPickupPerson $confirm) {}

    public function handle(Guardian $guardian, PickupPerson $person): PickupPerson
    {
        if (! PickupRules::mayManage($guardian, $person)) {
            throw new AuthorizationException('Only a parent with full access to the children can remove this person.');
        }
        if ($person->status === PickupPersonStatus::Removed) {
            return $person;
        }

        $wasActive = $person->status === PickupPersonStatus::Active;
        $person->forceFill(['status' => PickupPersonStatus::Removed, 'removed_at' => now(), 'removed_by' => $guardian->user_id, 'pin_hash' => null])->save();

        if ($wasActive) {
            $this->confirm->notify($guardian, $person, 'removed');
        }

        return $person;
    }
}
