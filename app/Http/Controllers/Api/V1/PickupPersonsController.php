<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Pickup\ConfirmPickupPerson;
use App\Actions\Pickup\PickupRules;
use App\Actions\Pickup\RegisterPickupPerson;
use App\Actions\Pickup\RemovePickupPerson;
use App\Http\Resources\V1\PickupPersonResource;
use App\Models\PickupPerson;
use App\Support\Files\PrivateFile;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who may collect the guardian's children (SPEC section 11): the list, adding a person (with an
 * SMS code to confirm), a new PIN, and removing a person. Every person is looked up through the
 * guardian's own children; anything else is "not found".
 */
class PickupPersonsController extends ParentController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $guardian = $this->guardian($request);

        return PickupPersonResource::collection(PickupRules::visibleTo($guardian)->latest('id')->get())
            ->additional(['can_manage' => PickupRules::managedChildIds($guardian)]);
    }

    public function store(Request $request, RegisterPickupPerson $register): PickupPersonResource
    {
        $photo = $request->file('photo');
        $person = $register->handle($this->guardian($request), [
            'name' => (string) $request->input('name', ''),
            'phone' => (string) $request->input('phone', ''),
            'relationship' => (string) $request->input('relationship', ''),
            'kind' => (string) $request->input('kind', ''),
            'vehicle_type' => $request->input('vehicle_type'),
            'vehicle_plate' => $request->input('vehicle_plate'),
            'student_ids' => array_values((array) $request->input('student_ids', [])),
            'valid_from' => $request->input('valid_from'),
            'valid_until' => $request->input('valid_until'),
        ], $photo instanceof UploadedFile ? $photo : null);

        return new PickupPersonResource($person->load(['links.student', 'guardian']));
    }

    public function confirm(Request $request, int $person, ConfirmPickupPerson $confirm): PickupPersonResource
    {
        $found = $this->person($request, $person);
        $confirm->handle($this->guardian($request), $found, (string) $request->input('code', ''));

        return new PickupPersonResource($found->fresh(['links.student', 'guardian']) ?? $found);
    }

    public function resendCode(Request $request, int $person, ConfirmPickupPerson $confirm): JsonResponse
    {
        $confirm->resendCode($this->guardian($request), $this->person($request, $person));

        return response()->json(['data' => ['sent' => true]]);
    }

    public function resendPin(Request $request, int $person, ConfirmPickupPerson $confirm): JsonResponse
    {
        $found = $this->person($request, $person);
        if (! PickupRules::mayManage($this->guardian($request), $found)) {
            throw new AuthorizationException('Only a parent with full access to the children can do this.');
        }
        $confirm->sendPin($found);

        return response()->json(['data' => ['sent' => true]]);
    }

    public function destroy(Request $request, int $person, RemovePickupPerson $remove): JsonResponse
    {
        $remove->handle($this->guardian($request), $this->person($request, $person));

        return response()->json(['data' => ['removed' => true]]);
    }

    public function photo(Request $request, int $person): Response
    {
        $found = $this->person($request, $person);

        return PrivateFile::response($found->photo_path, 'photo', $found->photo_mime);
    }

    private function person(Request $request, int $id): PickupPerson
    {
        return PickupRules::visibleTo($this->guardian($request))->findOrFail($id);
    }
}
