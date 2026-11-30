<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Boarding\RequestExeat;
use App\Actions\ParentApp\FindParentChild;
use App\Actions\Pickup\PickupRules;
use App\Enums\PickupPersonStatus;
use App\Enums\Residence;
use App\Models\Exeat;
use App\Models\GuardianStudent;
use App\Models\PickupPersonStudent;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Exeats in the parent app (SPEC section 12): the family's requests, the boarders they can ask
 * for (with who may collect each), asking, and cancelling.
 */
class ExeatsController extends ParentController
{
    public function index(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        $childIds = FindParentChild::visibleLinks($guardian)->pluck('student_id');

        $exeats = Exeat::with('student')->whereIn('student_id', $childIds)->latest('leaves_at')->limit(30)->get();

        $managed = PickupRules::managedChildIds($guardian);
        $boarders = Student::whereIn('id', $managed)->where('residence', Residence::Boarding->value)->orderBy('first_name')->get();

        return response()->json([
            'data' => $exeats->map(fn (Exeat $e) => [
                'id' => $e->id,
                'child' => ['id' => $e->student_id, 'name' => $e->student->first_name],
                'leaves_at' => $e->leaves_at->toIso8601String(),
                'returns_at' => $e->returns_at->toIso8601String(),
                'reason' => $e->reason,
                'collector' => $e->collector_name,
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'note' => $e->decision_note,
                'overdue' => $e->isOverdue(),
                'can_cancel' => in_array($e->student_id, $managed, true) && in_array($e->status->value, ['pending', 'approved'], true),
            ])->values(),
            'boarders' => $boarders->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->first_name,
                'collectors' => $this->collectors($s),
            ])->values(),
        ]);
    }

    public function store(Request $request, RequestExeat $requestExeat): JsonResponse
    {
        $exeat = $requestExeat->handle($this->guardian($request), [
            'student_id' => $request->integer('student_id'),
            'leaves_at' => (string) $request->input('leaves_at', ''),
            'returns_at' => (string) $request->input('returns_at', ''),
            'reason' => (string) $request->input('reason', ''),
            'collector' => (string) $request->input('collector', ''),
        ]);

        return response()->json(['data' => ['id' => $exeat->id, 'status' => $exeat->status->value]], 201);
    }

    public function destroy(Request $request, int $exeat, RequestExeat $requestExeat): JsonResponse
    {
        $guardian = $this->guardian($request);
        $found = Exeat::whereIn('student_id', FindParentChild::visibleLinks($guardian)->pluck('student_id'))->findOrFail($exeat);
        $requestExeat->cancel($guardian, $found);

        return response()->json(['data' => ['cancelled' => true]]);
    }

    /**
     * Who may collect the boarder on an exeat: guardians allowed to pick up, and active pickup persons.
     *
     * @return list<array{value: string, label: string}>
     */
    private function collectors(Student $student): array
    {
        $options = [];
        foreach (GuardianStudent::with('guardian')->where('student_id', $student->id)->where('can_pick_up', true)->get() as $link) {
            $options[] = ['value' => "guardian:{$link->guardian_id}", 'label' => "{$link->guardian->name} ({$link->relationship->label()})"];
        }
        $persons = PickupPersonStudent::with('person')->where('student_id', $student->id)
            ->whereHas('person', fn ($q) => $q->where('status', PickupPersonStatus::Active->value))->get();
        foreach ($persons as $link) {
            $options[] = ['value' => "person:{$link->pickup_person_id}", 'label' => "{$link->person->name} ({$link->person->relationship})"];
        }

        return $options;
    }
}
