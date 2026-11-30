<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Announcements\PermissionSlips;
use App\Actions\ParentApp\FindParentChild;
use App\Enums\GuardianAccess;
use App\Models\Enrolment;
use App\Models\PermissionSlip;
use App\Models\PermissionSlipAnswer;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Permission slips in the parent app: each slip for the family's children, with each child's
 * answer, and answering for a child.
 */
class PermissionSlipsController extends ParentController
{
    public function index(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        $links = FindParentChild::visibleLinks($guardian)->with('student')->get();
        $streams = Enrolment::current()->whereIn('student_id', $links->pluck('student_id'))->pluck('stream_id', 'student_id');

        $slips = PermissionSlip::whereNull('withdrawn_at')->where('answer_by', '>=', today()->subDays(30))
            ->where(function ($q) use ($streams): void {
                $q->whereRaw('1 = 0');
                foreach ($streams->unique() as $streamId) {
                    $q->orWhereJsonContains('stream_ids', (int) $streamId);
                }
            })
            ->latest('id')->get();
        $answers = PermissionSlipAnswer::whereIn('permission_slip_id', $slips->modelKeys())->whereIn('student_id', $links->pluck('student_id'))->get()
            ->keyBy(fn (PermissionSlipAnswer $a) => "{$a->permission_slip_id}-{$a->student_id}");

        return response()->json(['data' => $slips->map(fn (PermissionSlip $slip) => [
            'id' => $slip->id,
            'title' => $slip->title,
            'details' => $slip->details,
            'answer_by' => $slip->answer_by->toDateString(),
            'cost' => $slip->cost_pesewas === null ? null : Money::pesewas($slip->cost_pesewas)->format(),
            'open' => $slip->isOpen(),
            'children' => $links->filter(fn ($link) => in_array((int) ($streams[$link->student_id] ?? 0), $slip->stream_ids, true))
                ->map(fn ($link) => [
                    'id' => $link->student_id,
                    'name' => $link->student->first_name,
                    'answer' => ($answer = $answers->get("{$slip->id}-{$link->student_id}")) === null ? null : ($answer->agreed ? 'agreed' : 'declined'),
                    'can_answer' => $link->access_level === GuardianAccess::Full,
                ])->values(),
        ])->values()]);
    }

    public function answer(Request $request, int $slip, PermissionSlips $slips): JsonResponse
    {
        $guardian = $this->guardian($request);
        $student = FindParentChild::visibleLinks($guardian)->where('student_id', $request->integer('student_id'))->firstOrFail()->student;
        $found = PermissionSlip::findOrFail($slip);
        if (! PermissionSlips::concerns($found, $student)) {
            abort(404);
        }

        $answer = $slips->answer($guardian, $found, $student, $request->boolean('agreed'));

        return response()->json(['data' => ['agreed' => $answer->agreed, 'charged' => $answer->ledger_entry_id !== null]], 201);
    }
}
