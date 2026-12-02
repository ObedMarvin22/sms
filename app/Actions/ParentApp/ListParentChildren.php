<?php

namespace App\Actions\ParentApp;

use App\Enums\GuardianAccess;
use App\Models\AttendanceRecord;
use App\Models\Bill;
use App\Models\BusRider;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\LedgerEntry;
use App\Models\Term;
use App\Support\Fees\InstalmentSchedule;
use App\Support\Money\Money;
use App\Support\ParentApp\ParentChild;

/**
 * The guardian's children with today's attendance and, where they have full access, the balance.
 * A fixed number of queries however many children there are.
 */
class ListParentChildren
{
    /**
     * @return list<ParentChild>
     */
    public function handle(Guardian $guardian, ?int $onlyStudentId = null): array
    {
        $links = FindParentChild::visibleLinks($guardian)
            ->when($onlyStudentId !== null, fn ($query) => $query->where('student_id', $onlyStudentId))
            ->with(['student.currentEnrolment.stream.schoolClass'])
            ->get()
            ->sortBy(fn (GuardianStudent $link) => $link->student->first_name)
            ->values();

        $ids = $links->pluck('student_id')->all();

        $today = AttendanceRecord::whereIn('student_id', $ids)
            ->whereHas('session', fn ($query) => $query->whereDate('date', today()))
            ->get()
            ->keyBy('student_id');

        $fullIds = $links->filter(fn (GuardianStudent $link) => $link->access_level === GuardianAccess::Full)->pluck('student_id')->all();
        $balances = LedgerEntry::whereIn('student_id', $fullIds)
            ->groupBy('student_id')
            ->selectRaw('student_id, SUM(amount) as total')
            ->pluck('total', 'student_id');

        // This term's bills on an instalment plan, for "next due" (Parent app 2).
        $term = Term::current()->first();
        $bills = $term === null || $fullIds === [] ? collect() : Bill::with('instalments')->where('term_id', $term->id)
            ->whereIn('student_id', $fullIds)->get()->filter(fn (Bill $b) => $b->instalments->count() > 1)->keyBy('student_id');

        $riders = BusRider::current()->whereIn('student_id', $ids)->pluck('student_id')->flip();

        return array_values($links->map(function (GuardianStudent $link) use ($today, $fullIds, $balances, $bills, $riders): ParentChild {
            $full = in_array($link->student_id, $fullIds, true);
            $owing = (int) ($balances[$link->student_id] ?? 0);
            $bill = $bills->get($link->student_id);

            return new ParentChild(
                $link,
                $today->get($link->student_id)?->status,
                $full ? Money::pesewas($owing) : null,
                $bill === null ? null : InstalmentSchedule::next($bill, $owing),
                $riders->has($link->student_id),
            );
        })->all());
    }
}
