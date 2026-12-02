<?php

namespace App\Http\Controllers;

use App\Actions\Payroll\PayrollLedger;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\StaffLoan;
use App\Models\User;
use App\Support\Pdf\SchoolLogo;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payslips as PDF (Sprint 15, step 4): one payslip for the person or payroll staff (staff see
 * theirs only once the month is approved), or every payslip of a month in one file for payroll
 * staff to print and hand out (Obed's choice D).
 */
class PayslipPdfController extends Controller
{
    public function one(Request $request, CurrentSchool $currentSchool, int $payslip): Response
    {
        $user = $this->user($request);
        $slip = Payslip::with(['run', 'staff', 'lines'])->findOrFail($payslip);
        $payroll = $user->can('view-payroll');
        abort_unless($payroll || ($slip->staff->user_id === $user->id && $slip->run->status->locked()), 404);

        return $this->pdf($currentSchool, $slip->run, [$slip], Str::slug("payslip {$slip->snapshot['name']} {$slip->run->month->format('Y-m')}"));
    }

    public function all(Request $request, CurrentSchool $currentSchool, int $run): Response
    {
        abort_unless($this->user($request)->can('view-payroll'), 403);
        $found = PayrollRun::findOrFail($run);
        $slips = array_values(Payslip::with(['staff', 'lines'])->where('payroll_run_id', $found->id)->get()->sortBy(fn (Payslip $p) => $p->snapshot['name'])->all());

        return $this->pdf($currentSchool, $found, $slips, Str::slug("payslips {$found->month->format('Y-m')}"));
    }

    /**
     * @param  list<Payslip>  $slips
     */
    private function pdf(CurrentSchool $currentSchool, PayrollRun $run, array $slips, string $name): Response
    {
        $school = $currentSchool->require();
        $ytd = [];
        $loans = [];
        foreach ($slips as $slip) {
            $ytd[$slip->id] = Payslip::query()->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
                ->where('payslips.staff_id', $slip->staff_id)->whereIn('payroll_runs.status', ['approved', 'paid'])
                ->whereYear('payroll_runs.month', $run->month->year)->whereDate('payroll_runs.month', '<=', $run->month)
                ->selectRaw('SUM(payslips.gross) AS gross, SUM(payslips.paye) AS paye, SUM(payslips.ssnit_employee) AS ssnit, SUM(payslips.net) AS net')->toBase()->first();
            foreach ($slip->lines->whereNotNull('staff_loan_id') as $line) {
                $loan = StaffLoan::find($line->staff_loan_id);
                if ($loan !== null) {
                    $repaid = PayrollLedger::repaid($loan, before: $run->month) + $line->amount;
                    $loans[$slip->id][] = ['label' => $loan->label, 'left' => max(0, $loan->principal - $repaid)];
                }
            }
        }

        return Pdf::loadView('pdf.payslip', [
            'school' => $school, 'logo' => SchoolLogo::dataUri($school->logo_path), 'run' => $run, 'slips' => $slips,
            'ytd' => $ytd, 'loans' => $loans, 'printedAt' => now(),
        ])->setPaper('a4')->download("{$name}.pdf");
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
