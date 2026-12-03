<?php

namespace App\Http\Controllers;

use App\Actions\Transport\TransportReports;
use App\Support\Reports\ReportExport;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads a transport report as Excel or PDF (transport.manage, checked by the route), with the
 * same filters as on screen (Sprint 16, step 5).
 */
class TransportReportController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $currentSchool, TransportReports $reports, string $report): Response
    {
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $route = $request->filled('route') ? $request->integer('route') : null;
        $from = (string) $request->query('from', today()->toDateString());
        $to = (string) $request->query('to', today()->toDateString());

        $table = match ($report) {
            'riders' => $reports->riders($route),
            'trips' => $reports->trips($from, $to, $route),
            'handovers' => $reports->handovers($from, $to),
            default => abort(404),
        };

        return ReportExport::download($table, $currentSchool->require(), $format);
    }
}
