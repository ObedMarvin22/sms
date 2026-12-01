<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Meetings\BookSlot;
use App\Actions\Meetings\MeetingRules;
use App\Actions\ParentApp\FindParentChild;
use App\Models\Guardian;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\PtaMeetingTeacher;
use App\Models\Student;
use App\Support\Meetings\MeetingSlots;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PTA meetings in the parent app (Sprint 12, step 3): the coming meetings that include one of
 * the family's children, each child's teachers with their free times, and booking, moving and
 * cancelling a time.
 */
class MeetingsController extends ParentController
{
    public function index(Request $request): JsonResponse
    {
        $guardian = $this->guardian($request);
        $children = Student::with('currentEnrolment.stream')
            ->whereIn('id', FindParentChild::visibleLinks($guardian)->select('student_id'))
            ->orderBy('first_name')->get();

        $data = [];
        foreach (PtaMeeting::whereDate('meets_on', '>=', CarbonImmutable::today())->orderBy('meets_on')->get() as $meeting) {
            $rows = $this->children($meeting, $guardian, $children);
            if ($rows !== []) {
                $data[] = $this->meeting($meeting, $guardian, $rows);
            }
        }

        return response()->json(['data' => $data]);
    }

    public function store(Request $request, int $meeting, BookSlot $bookSlot): JsonResponse
    {
        $booking = $bookSlot->book(
            $this->guardian($request), PtaMeeting::findOrFail($meeting), $request->integer('student_id'), $request->integer('staff_id'),
            (string) $request->input('starts_at', ''), (string) $request->input('topic', ''),
        );

        return response()->json(['data' => $this->confirmation($booking)], 201);
    }

    public function update(Request $request, int $booking, BookSlot $bookSlot): JsonResponse
    {
        $guardian = $this->guardian($request);
        $moved = $bookSlot->move($guardian, $this->mine($guardian, $booking), (string) $request->input('starts_at', ''));

        return response()->json(['data' => $this->confirmation($moved)]);
    }

    public function destroy(Request $request, int $booking, BookSlot $bookSlot): JsonResponse
    {
        $guardian = $this->guardian($request);
        $bookSlot->cancel($guardian, $this->mine($guardian, $booking));

        return response()->json(['data' => ['cancelled' => true]]);
    }

    private function mine(Guardian $guardian, int $booking): PtaBooking
    {
        return PtaBooking::where('guardian_id', $guardian->id)->findOrFail($booking);
    }

    /**
     * @return array<string, mixed>
     */
    private function confirmation(PtaBooking $booking): array
    {
        return ['id' => $booking->id, 'starts_at' => substr($booking->starts_at, 0, 5), 'teacher' => $booking->staff->full_name];
    }

    /**
     * @param  list<array<string, mixed>>  $children
     * @return array<string, mixed>
     */
    private function meeting(PtaMeeting $meeting, Guardian $guardian, array $children): array
    {
        $now = CarbonImmutable::now();
        $busy = PtaBooking::with('staff')->where(['pta_meeting_id' => $meeting->id, 'guardian_id' => $guardian->id])->get()
            ->mapWithKeys(fn (PtaBooking $b) => [substr($b->starts_at, 0, 5) => $b->staff->full_name]);

        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'when' => $meeting->when(),
            'meets_on' => $meeting->meets_on->toDateString(),
            'note' => $meeting->note,
            'booking' => $meeting->bookingIsOpen($now) ? 'open' : ($now->lt($meeting->booking_opens_at) ? 'soon' : 'closed'),
            'opens' => $meeting->booking_opens_at->format('D j M, H:i'),
            'closes' => $meeting->booking_closes_at->format('D j M, H:i'),
            'slot_minutes' => $meeting->slot_minutes,
            'slots' => array_column(MeetingSlots::for($meeting), 'start'),
            'busy' => (object) $busy->all(), // "HH:MM" => teacher the parent is with then
            'children' => $children,
        ];
    }

    /**
     * Each of the family's children at this meeting, with the teachers their parents can book.
     *
     * @param  iterable<Student>  $children
     * @return list<array<string, mixed>>
     */
    private function children(PtaMeeting $meeting, Guardian $guardian, iterable $children): array
    {
        $settings = PtaMeetingTeacher::where('pta_meeting_id', $meeting->id)->get()->keyBy('staff_id');
        $bookings = PtaBooking::with('guardian')->where('pta_meeting_id', $meeting->id)->get();
        $booked = $bookings->groupBy('staff_id')->map(fn ($list) => $list->map(fn (PtaBooking $b) => substr($b->starts_at, 0, 5))->values()->all());

        $rows = [];
        foreach ($children as $child) {
            $teachers = MeetingRules::forStudent($meeting, $child);
            if ($teachers === []) {
                continue;
            }
            $rows[] = [
                'id' => $child->id,
                'name' => $child->first_name,
                'stream' => $child->currentEnrolment?->stream?->full_name,
                'teachers' => array_map(function (array $t) use ($meeting, $guardian, $child, $settings, $booked, $bookings): array {
                    $staff = $t['staff'];
                    $mine = $bookings->first(fn (PtaBooking $b) => $b->staff_id === $staff->id && $b->student_id === $child->id);

                    return [
                        'id' => $staff->id,
                        'name' => $staff->full_name,
                        'role' => $t['role'],
                        'location' => $settings->get($staff->id)?->location,
                        'free' => BookSlot::freeTimes($meeting, $staff, $settings->get($staff->id)->blocked ?? [], $booked->get($staff->id, [])),
                        'booking' => $mine === null ? null : [
                            'id' => $mine->id,
                            'starts_at' => substr($mine->starts_at, 0, 5),
                            'topic' => $mine->topic,
                            'mine' => $mine->guardian_id === $guardian->id,
                            'by' => $mine->guardian->name ?? $mine->walk_in_name,
                        ],
                    ];
                }, $teachers),
            ];
        }

        return $rows;
    }
}
