<?php

namespace App\Actions\Boarding;

use App\Actions\Pickup\HandoverRules;
use App\Actions\Pickup\PickupRules;
use App\Enums\ExeatStatus;
use App\Models\Exeat;
use App\Models\Guardian;
use App\Models\User;
use App\Notifications\ExeatDecided;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * The house master of the boarder's house, or a head, approves or declines an exeat (with an
 * optional note; a reason is needed to decline), and the guardians are told. recordReturn()
 * marks the boarder back at school. Logged.
 */
class DecideExeat
{
    public function handle(User $user, Exeat $exeat, bool $approve, string $note = ''): Exeat
    {
        if (! ExeatRules::canDecide($user, $exeat)) {
            throw new AuthorizationException("Only the boarder's house master or a head can decide this exeat.");
        }
        if ($exeat->status !== ExeatStatus::Pending) {
            throw ValidationException::withMessages(['exeat' => 'This exeat has already been decided.']);
        }
        $note = trim($note);
        if (! $approve && mb_strlen($note) < 3) {
            throw ValidationException::withMessages(['note' => 'Say why you are declining, so the parent knows.']);
        }

        $exeat->forceFill([
            'status' => $approve ? ExeatStatus::Approved : ExeatStatus::Declined,
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => $note === '' ? null : mb_substr($note, 0, 500),
        ])->save();

        foreach (Guardian::whereIn('id', PickupRules::guardiansOf([$exeat->student_id]))->get() as $guardian) {
            $guardian->notify(new ExeatDecided($exeat));
        }

        return $exeat;
    }

    public function recordReturn(User $user, Exeat $exeat): Exeat
    {
        if (! ExeatRules::canDecide($user, $exeat) && ! HandoverRules::canHandle($user, $exeat->student)) {
            throw new AuthorizationException('You cannot record this return.');
        }
        if ($exeat->status !== ExeatStatus::Out) {
            throw ValidationException::withMessages(['exeat' => 'This boarder is not out on this exeat.']);
        }
        $exeat->forceFill(['status' => ExeatStatus::Returned, 'returned_at' => now(), 'return_recorded_by' => $user->id])->save();

        return $exeat;
    }
}
