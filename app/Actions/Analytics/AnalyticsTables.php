<?php

namespace App\Actions\Analytics;

use App\Models\SchoolClass;
use App\Models\Term;
use App\Support\Analytics\Figure;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;

/**
 * The analytics pages as tables to take away (Sprint 13, step 6; Obed's choice F): each page's
 * panels as sections, for an Excel workbook (a sheet per panel) or a PDF, through the same
 * ReportExport the finance reports use. Same figures as on screen.
 */
class AnalyticsTables
{
    public function for(string $page, Term $term, ?int $classId = null): ReportTable
    {
        $class = $classId === null ? null : SchoolClass::find($classId);
        $filters = [$term->name.', '.$term->academicYear->name, $class->name ?? 'Whole school'];

        return match ($page) {
            'attendance' => $this->attendance($term, $class?->id, $filters),
            'fees' => $this->fees($term, $class?->id, $filters),
            'results' => $this->results($term, $class?->id, $filters),
            'people' => $this->people($term, [$filters[0]]),
            default => abort(404),
        };
    }

    /**
     * @param  list<string>  $filters
     */
    private function attendance(Term $term, ?int $classId, array $filters): ReportTable
    {
        $f = app(AttendanceFigures::class);
        $week = fn (string $d) => CarbonImmutable::parse($d)->format('j M');
        $streams = $f->byStream($term, $classId);
        $weeks = $streams === [] ? [] : array_keys($streams[0]['weeks']);
        $pupils = $f->byPupil($term, $classId);
        usort($pupils, fn ($a, $b) => [$a['rate'], $a['name']] <=> [$b['rate'], $b['name']]);

        return (new ReportTable('Attendance analytics', $filters))
            ->section('By week', ['Week starting', 'Marks', 'Present or late', 'Attendance'],
                array_map(fn ($w) => [$week($w['start']), $w['total'], $w['present'], Figure::format($w['rate'], 'percent')], $f->weekly($term, $classId)), null, [1, 2, 3])
            ->section('By class', ['Class', 'Attendance', 'Late marks', 'Registers not taken', ...array_map($week, $weeks)],
                array_map(fn ($s) => [$s['stream'], Figure::format($s['rate'], 'percent'), $s['late'], $s['missing'], ...array_map(fn ($v) => Figure::format($v, 'percent'), array_values($s['weeks']))], $streams), null, [1, 2, 3])
            ->section('Pupils', ['Pupil', 'Class', 'Days marked', 'Present or late', 'Late', 'Absent', 'Excused', 'Attendance'],
                array_map(fn ($p) => [$p['name'], $p['stream'], $p['marked'], $p['present'], $p['late'], $p['absent'], $p['excused'], Figure::format($p['rate'], 'percent')], $pupils), null, [2, 3, 4, 5, 6, 7]);
    }

    /**
     * @param  list<string>  $filters
     */
    private function fees(Term $term, ?int $classId, array $filters): ReportTable
    {
        $f = app(FeeFigures::class)->handle($term, $classId);
        $money = fn (int $p) => Figure::format($p, 'money');

        return (new ReportTable('Fee analytics', $filters))
            ->section('Summary', ['Measure', 'Amount'], [
                ['Billed this term', $money($f['billed'])], ['Paid against this term\'s bills', $money($f['paid'])],
                ['Bills paid', Figure::format($f['rate'], 'percent')], ['Money in this term', $money($f['collected'])],
                ['Owed now', $money($f['owing'])], ['Of which overdue', $money($f['overdue'])], ['Pupils owing', $f['debtors']],
            ], null, [1])
            ->section('By class', ['Class', 'Billed', 'Paid', 'Owed', 'Paid %'],
                array_map(fn ($c) => [$c['class'], $money($c['net']), $money($c['paid']), $money($c['owing']), Figure::format($c['rate'], 'percent')], $f['classes']), null, [1, 2, 3, 4])
            ->section('By method', ['Method', 'Payments', 'Amount'], array_map(fn ($m) => [$m['label'], $m['count'], $money($m['total'])], $f['methods']), null, [1, 2])
            ->section('Owed by age', ['Age', 'Amount'], array_map(fn ($a) => [$a['label'], $money($a['total'])], $f['ages']), ['Total', $money($f['owing'])], [1]);
    }

    /**
     * @param  list<string>  $filters
     */
    private function results(Term $term, ?int $classId, array $filters): ReportTable
    {
        $f = app(ResultFigures::class)->handle($term, $classId);
        $score = fn (?float $v) => Figure::format($v, 'score');
        $pct = fn (?float $v) => Figure::format($v, 'percent');

        return (new ReportTable('Results analytics', $filters))
            ->section('By class', ['Class', 'Results', 'Average', 'Pass rate', 'Average last term'],
                array_map(fn ($c) => [$c['label'], $c['count'], $score($c['average']), $pct($c['pass']), $score($c['before'])], $f['classes']), null, [1, 2, 3, 4])
            ->section('By subject', ['Subject', 'Results', 'Average', 'Pass rate', 'Average last term', ...array_column(ResultFigures::BANDS, 'label')],
                array_map(fn ($s) => [$s['label'], $s['count'], $score($s['average']), $pct($s['pass']), $score($s['before']), ...$s['bands']], $f['subjects']), null, [1, 2, 3, 4])
            ->section('Averages that fell', ['Pupil', 'Class', 'Last term', 'This term', 'Change'],
                array_map(fn ($p) => [$p['name'], $p['stream'], $score($p['before']), $score($p['now']), sprintf('%+.1f', $p['change'])], $f['falling']), null, [2, 3, 4])
            ->section('By teacher (internal use)', ['Teacher', 'Teaches', 'Results', 'Average', 'Pass rate'],
                array_map(fn ($t) => [$t['name'], $t['teaches'], $t['count'], $score($t['average']), $pct($t['pass'])], $f['teachers']), null, [2, 3, 4]);
    }

    /**
     * @param  list<string>  $filters
     */
    private function people(Term $term, array $filters): ReportTable
    {
        $f = app(PeopleFigures::class)->handle($term);
        $t = $f['totals'];

        return (new ReportTable('Pupils and families', $filters))
            ->section('On roll by class', ['Class', 'Girls', 'Boys', 'Not recorded', 'Joined this term', 'Left this term'],
                array_map(fn ($c) => [$c['label'], $c['girls'], $c['boys'], $c['unknown'], $c['joined'], $c['left']], $f['classes']),
                ['Total', $t['girls'], $t['boys'], $t['unknown'], $t['joined'], $t['left']], [1, 2, 3, 4, 5])
            ->section('Applications this year', ['Where it stands', 'Applications'], array_map(fn ($a) => [$a['label'], $a['count']], $f['applications']), ['All applications', $f['received']], [1])
            ->section('PTA meetings', ['Meeting', 'When', 'Booked', 'Walk-ins', 'Came'],
                array_map(fn ($m) => [$m['title'], $m['when'], $m['booked'], $m['walk_ins'], $m['past'] ? Figure::format($m['turnout'], 'percent') : 'To come'], $f['meetings']), null, [2, 3, 4]);
    }
}
