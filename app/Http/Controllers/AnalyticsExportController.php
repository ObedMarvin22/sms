<?php

namespace App\Http\Controllers;

use App\Actions\Analytics\AnalyticsTables;
use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Analytics\PeopleFigures;
use App\Actions\Analytics\ResultFigures;
use App\Actions\Analytics\SchoolOverview;
use App\Enums\PermissionKey;
use App\Models\Term;
use App\Models\User;
use App\Support\Pdf\SchoolLogo;
use App\Support\Reports\ReportExport;
use App\Support\Tenancy\CurrentSchool;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Taking the analytics away (Sprint 13, step 6; Obed's choice F): each page as an Excel
 * workbook or PDF with the same filters as on screen, and a one-page "Term at a glance" for
 * board and PTA executive meetings. analytics.view is checked by the route; fees also need
 * finance.view.
 */
class AnalyticsExportController extends Controller
{
    public function page(Request $request, CurrentSchool $currentSchool, string $page): Response
    {
        if ($page === 'fees') {
            abort_unless($this->user($request)->can('view-fee-analytics'), 403);
        }
        $term = $this->term($request);
        $table = app(AnalyticsTables::class)->for($page, $term, $request->filled('class') ? $request->integer('class') : null);

        return ReportExport::download($table, $currentSchool->require(), $request->query('format') === 'pdf' ? 'pdf' : 'xlsx');
    }

    public function glance(Request $request, CurrentSchool $currentSchool): Response
    {
        $term = $this->term($request);
        $overview = app(SchoolOverview::class);
        $school = $currentSchool->require();
        $results = app(ResultFigures::class)->handle($term);

        return Pdf::loadView('pdf.term-at-a-glance', [
            'school' => $school,
            'logo' => SchoolLogo::dataUri($school->logo_path),
            'term' => $term,
            'o' => $overview->handle($term),
            'fees' => $this->user($request)->can(PermissionKey::FinanceView->value) ? $overview->fees($term) : null,
            'classes' => app(AttendanceFigures::class)->byStream($term),
            'results' => $results,
            'people' => app(PeopleFigures::class)->handle($term),
            'printedAt' => now(),
        ])->setPaper('a4')->download(Str::slug("{$term->name} {$term->academicYear->name} at a glance").'.pdf');
    }

    private function term(Request $request): Term
    {
        $id = $request->integer('term') ?: (int) Term::current()->value('id');

        return Term::with('academicYear')->whereKey($id)->firstOrFail();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
