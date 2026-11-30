<?php

namespace App\Http\Controllers;

use App\Actions\Pickup\HandoverRules;
use App\Models\OneTimePickup;
use App\Models\PickupPerson;
use App\Models\PickupRestriction;
use App\Models\User;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photos on the handover screen (pickup persons, substitutes, restricted people), for staff who
 * hand children over (pickup.release). Restricted people's photos are for heads too.
 */
class PickupPhotoController extends Controller
{
    public function __invoke(Request $request, string $kind, int $id): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && HandoverRules::canUse($user), 403);

        $record = match ($kind) {
            'person' => PickupPerson::findOrFail($id),
            'substitute' => OneTimePickup::findOrFail($id),
            'restriction' => PickupRestriction::findOrFail($id),
            default => abort(404),
        };

        return PrivateFile::response($record->photo_path, 'photo', $record->photo_mime);
    }
}
