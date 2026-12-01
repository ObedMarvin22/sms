<?php

namespace App\Actions\Admissions;

use App\Enums\ApplicationStatus as S;
use App\Models\AdmissionApplication;
use App\Models\AdmissionIntake;
use App\Support\Money\Money;

/**
 * The admissions summary (step 6): for each class open for applications, how many applied, were
 * invited, offered, accepted and admitted, how many places are left, and the fees collected.
 * Two queries, however many applications there are.
 */
class AdmissionsSummary
{
    /**
     * @return array{rows: list<array{intake: AdmissionIntake, applied: int, invited: int, offered: int, accepted: int, admitted: int, closed: int, left: int|null, fees: Money}>, totals: array{applied: int, admitted: int, fees: Money}}
     */
    public function handle(): array
    {
        $intakes = AdmissionIntake::with('schoolClass')->get()->sortBy(fn (AdmissionIntake $i) => [$i->entry_year, $i->schoolClass->sequence])->values();
        $counts = AdmissionApplication::query()->selectRaw('admission_intake_id, status, COUNT(*) AS n, COALESCE(SUM(CASE WHEN fee_paid_at IS NOT NULL THEN fee ELSE 0 END), 0) AS fees')
            ->groupBy('admission_intake_id', 'status')->toBase()->get()->groupBy('admission_intake_id'); // plain rows: status as stored

        $rows = [];
        $applied = 0;
        $admitted = 0;
        $fees = 0;
        foreach ($intakes as $intake) {
            $by = [];
            $paid = 0;
            foreach ($counts->get($intake->id, collect()) as $row) {
                $by[(string) $row->status] = (int) $row->n;
                $paid += (int) $row->fees;
            }
            $n = fn (S ...$statuses): int => array_sum(array_map(fn (S $s) => $by[$s->value] ?? 0, $statuses));
            $row = [
                'intake' => $intake,
                'applied' => array_sum($by),
                'invited' => $n(S::Invited),
                'offered' => $n(S::Offered),
                'accepted' => $n(S::Accepted),
                'admitted' => $n(S::Admitted),
                'closed' => $n(S::Declined, S::Withdrawn),
                // Places taken: offered, accepted or admitted.
                'left' => $intake->places === null ? null : max(0, $intake->places - $n(S::Offered, S::Accepted, S::Admitted)),
                'fees' => Money::pesewas($paid),
            ];
            $rows[] = $row;
            $applied += $row['applied'];
            $admitted += $row['admitted'];
            $fees += $paid;
        }

        return ['rows' => $rows, 'totals' => ['applied' => $applied, 'admitted' => $admitted, 'fees' => Money::pesewas($fees)]];
    }
}
