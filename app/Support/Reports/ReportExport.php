<?php

namespace App\Support\Reports;

use App\Exports\SheetFromArray;
use App\Models\School;
use App\Support\Pdf\SchoolLogo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads a ReportTable as Excel (a sheet per section, totals as the last row) or as an A4 PDF
 * with the school's header (dompdf, landscape when the tables are wide).
 */
final class ReportExport
{
    public static function download(ReportTable $report, School $school, string $format): Response
    {
        $name = Str::slug($report->title).'-'.now()->format('Y-m-d');

        if ($format === 'pdf') {
            $wide = max(array_map(fn (array $s) => count($s['columns']), $report->sections() ?: [['columns' => []]])) > 6;

            return Pdf::loadView('pdf.report', [
                'report' => $report,
                'school' => $school,
                'logo' => SchoolLogo::dataUri($school->logo_path),
                'printedAt' => now(),
            ])->setPaper('a4', $wide ? 'landscape' : 'portrait')->download("{$name}.pdf");
        }

        return Excel::download(self::workbook($report), "{$name}.xlsx");
    }

    private static function workbook(ReportTable $report): Export
    {
        $sheets = [];
        foreach ($report->sections() as $section) {
            $rows = $section['rows'];
            if ($section['totals'] !== null) {
                $rows[] = $section['totals'];
            }
            $sheets[] = new SheetFromArray(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $section['title']) ?? 'Sheet', 0, 31), $section['columns'], $rows);
        }

        return new class($sheets) implements Export, WithMultipleSheets
        {
            /**
             * @param  list<SheetFromArray>  $sheets
             */
            public function __construct(private array $sheets) {}

            /**
             * @return list<SheetFromArray>
             */
            public function sheets(): array
            {
                return $this->sheets;
            }
        };
    }
}
