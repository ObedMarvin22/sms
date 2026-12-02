<?php

namespace App\Http\Controllers;

use App\Actions\Payroll\PayrollFiles;
use App\Models\PayrollRun;
use App\Support\Reports\ReportExport;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payment lists and the SSNIT and GRA files for an approved month (Sprint 15, step 5), as Excel
 * or PDF, for payroll staff (checked by the route).
 */
class PayrollFilesController extends Controller
{
    public function __invoke(Request $request, CurrentSchool $currentSchool, int $run, string $file): Response
    {
        $table = app(PayrollFiles::class)->table(PayrollRun::findOrFail($run), $file);

        return ReportExport::download($table, $currentSchool->require(), $request->query('format') === 'pdf' ? 'pdf' : 'xlsx');
    }
}
