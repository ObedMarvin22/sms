<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\ParentApp\FindParentChild;
use App\Actions\Pickup\RegisterSubstitute;
use App\Models\OneTimePickup;
use App\Models\Student;
use App\Support\Settings\SchoolSettings;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * One-time substitutes in the parent app: today's and coming ones for the guardian's children,
 * naming one, and cancelling one. The code is never returned: it went to the substitute.
 */
class OneTimePickupsController extends ParentController
{
    public function index(Request $request, CurrentSchool $currentSchool): JsonResponse
    {
        $items = $this->visible($request)->with(['students', 'guardian'])
            ->whereDate('pickup_on', '>=', today()->toDateString())->whereNull('cancelled_at')
            ->orderBy('pickup_on')->get();

        return response()->json([
            'data' => $items->map(fn (OneTimePickup $s) => $this->present($request, $s))->values(),
            'cutoff' => RegisterSubstitute::cutoff(SchoolSettings::for($currentSchool->require())->all()),
        ]);
    }

    public function store(Request $request, RegisterSubstitute $register): JsonResponse
    {
        $photo = $request->file('photo');
        $substitute = $register->handle($this->guardian($request), [
            'name' => (string) $request->input('name', ''),
            'phone' => (string) $request->input('phone', ''),
            'relationship' => (string) $request->input('relationship', ''),
            'student_ids' => array_values((array) $request->input('student_ids', [])),
            'pickup_on' => $request->input('pickup_on'),
        ], $photo instanceof UploadedFile ? $photo : null);

        return response()->json(['data' => $this->present($request, $substitute->load(['students', 'guardian']))], 201);
    }

    public function destroy(Request $request, int $substitute, RegisterSubstitute $register): JsonResponse
    {
        $register->cancel($this->guardian($request), $this->visible($request)->findOrFail($substitute));

        return response()->json(['data' => ['cancelled' => true]]);
    }

    /**
     * @return Builder<OneTimePickup>
     */
    private function visible(Request $request): Builder
    {
        $childIds = FindParentChild::visibleLinks($this->guardian($request))->pluck('student_id');

        return OneTimePickup::query()->whereHas('students', fn ($q) => $q->whereIn('students.id', $childIds));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Request $request, OneTimePickup $substitute): array
    {
        return [
            'id' => $substitute->id,
            'name' => $substitute->name,
            'phone' => $substitute->phone,
            'relationship' => $substitute->relationship,
            'pickup_on' => $substitute->pickup_on->toDateString(),
            'used' => $substitute->used_at !== null,
            'added_by' => $substitute->guardian->name,
            'added_by_me' => $substitute->guardian_id === $this->guardian($request)->id,
            'children' => $substitute->students->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->first_name])->values(),
        ];
    }
}
