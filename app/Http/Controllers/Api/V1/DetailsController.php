<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Guardians\DetailChanges;
use App\Actions\ParentApp\FindParentChild;
use App\Enums\GuardianAccess;
use App\Models\DetailChangeRequest;
use App\Models\GuardianStudent;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Update my details" in the parent app: what the school has on file (the guardian's contact
 * details; for each child with full access, emergency contacts and medical notes), the requests
 * waiting for the school, and asking for a change.
 */
class DetailsController extends ParentController
{
    public function show(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        $links = FindParentChild::visibleLinks($guardian)->with('student')->where('access_level', GuardianAccess::Full->value)->get();

        return response()->json([
            'contact' => DetailChanges::currentContact($guardian),
            'phone' => $guardian->phone,
            'children' => $links->map(fn (GuardianStudent $link) => [
                'id' => $link->student_id,
                'name' => $link->student->first_name,
                'emergency' => DetailChanges::currentEmergency($link->student)['contacts'],
                'medical' => DetailChanges::currentMedical($link->student),
            ])->values(),
            'requests' => DetailChangeRequest::with('student')->where('guardian_id', $guardian->id)->latest('id')->limit(10)->get()
                ->map(fn (DetailChangeRequest $r) => [
                    'id' => $r->id,
                    'kind' => $r->kind,
                    'child' => $r->student?->first_name,
                    'status' => $r->status,
                    'note' => $r->note,
                    'asked_at' => $r->created_at->toIso8601String(),
                ])->values(),
        ]);
    }

    public function store(Request $request, DetailChanges $changes): JsonResponse
    {
        $guardian = $this->guardian($request);
        $kind = (string) $request->input('kind', '');
        $student = $kind === 'contact' ? null : Student::whereIn('id', FindParentChild::visibleLinks($guardian)->select('student_id'))->findOrFail($request->integer('student_id'));

        $change = $changes->request($guardian, $kind, (array) $request->input('proposed', []), $student);

        return response()->json(['data' => ['id' => $change->id, 'status' => $change->status]], 201);
    }
}
