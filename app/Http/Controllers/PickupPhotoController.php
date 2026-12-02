<?php

namespace App\Http\Controllers;

use App\Actions\Pickup\HandoverRules;
use App\Actions\Transport\RunTrip;
use App\Models\BusRider;
use App\Models\OneTimePickup;
use App\Models\PickupPerson;
use App\Models\PickupRestriction;
use App\Models\User;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photos on the handover screen (pickup persons, substitutes, restricted people), for staff who
 * hand children over (pickup.release). Restricted people's photos are for heads too. Bus staff
 * (Sprint 16) see the photos for pupils riding a route they run, to check faces at the stop.
 */
class PickupPhotoController extends Controller
{
    public function __invoke(Request $request, string $kind, int $id): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $record = match ($kind) {
            'person' => PickupPerson::findOrFail($id),
            'substitute' => OneTimePickup::findOrFail($id),
            'restriction' => PickupRestriction::findOrFail($id),
            default => abort(404),
        };
        abort_unless(HandoverRules::canUse($user) || $this->onTheirBus($user, $record), 403);

        return PrivateFile::response($record->photo_path, 'photo', $record->photo_mime);
    }

    /**
     * Whether the photo belongs to a pupil riding a route this bus attendant or driver runs.
     */
    private function onTheirBus(User $user, PickupPerson|OneTimePickup|PickupRestriction $record): bool
    {
        if (! $user->can('ride-bus')) {
            return false;
        }
        $studentIds = match (true) {
            $record instanceof PickupPerson => $record->links()->pluck('student_id')->all(),
            $record instanceof OneTimePickup => $record->students()->pluck('students.id')->all(),
            default => [$record->student_id],
        };
        $routeIds = RunTrip::routesFor($user)->pluck('id')->all();

        return BusRider::current()->whereIn('student_id', $studentIds)->whereIn('bus_route_id', $routeIds)->exists();
    }
}
