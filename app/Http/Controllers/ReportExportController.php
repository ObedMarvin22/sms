<?php

namespace App\Http\Controllers;

use App\Actions\Fees\FeeRules;
use App\Actions\Reports\BillingSummaryReport;
use App\Actions\Reports\CollectionsReport;
use App\Actions\Reports\DebtorsReport;
use App\Models\Term;
use App\Support\Reports\ReportExport;
use App\Support\Reports\ReportTable;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads a finance report as Excel or PDF (finance.view, checked by the route), with the same
 * filters as on screen. Each report builds its own ReportTable.
 */
class ReportExportController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $currentSchool, string $report): Response
    {
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';

        return ReportExport::download($this->table($request, $report), $currentSchool->require(), $format);
    }

    private function table(Request $request, string $report): ReportTable
    {
        $class = $request->filled('class') ? $request->integer('class') : null;

        return match ($report) {
            'collections' => app(CollectionsReport::class)->table(
                (string) $request->query('from', today()->toDateString()),
                (string) $request->query('to', today()->toDateString()),
                (string) $request->query('method', ''),
                $class,
            ),
            'debtors' => app(DebtorsReport::class)->table([
                'class_id' => $class,
                'level' => (string) $request->query('level', ''),
                'residence' => (string) $request->query('residence', ''),
                'min' => $request->filled('min') ? FeeRules::amount((string) $request->query('min'), 'min')->pesewas : null,
                'overdue_only' => $request->boolean('overdue'),
            ]),
            'billing' => app(BillingSummaryReport::class)->table(
                Term::with('academicYear')->whereKey($request->integer('term') ?: (int) Term::current()->value('id'))->firstOrFail(),
            ),
            default => abort(404),
        };
    }
}
