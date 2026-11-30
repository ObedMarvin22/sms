<?php

namespace App\Support\Reports;

/**
 * A finance report ready to export: a title, the filters it was run with, and one or more
 * sections, each a table with a heading row, rows and an optional totals row. The same object
 * becomes an Excel workbook (a sheet per section) or a printable PDF (ReportExport).
 */
final class ReportTable
{
    /** @var list<array{title: string, columns: list<string>, rows: list<list<string|int|float>>, totals: list<string|int|float>|null, right: list<int>}> */
    private array $sections = [];

    /**
     * @param  list<string>  $filters  e.g. ["1 Oct 2026 to 31 Oct 2026", "Cash only"]
     */
    public function __construct(public readonly string $title, public readonly array $filters = []) {}

    /**
     * @param  list<string>  $columns
     * @param  list<list<string|int|float>>  $rows
     * @param  list<string|int|float>|null  $totals
     * @param  list<int>  $right  column indexes to align right (amounts)
     */
    public function section(string $title, array $columns, array $rows, ?array $totals = null, array $right = []): self
    {
        $this->sections[] = ['title' => $title, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'right' => $right];

        return $this;
    }

    /**
     * @return list<array{title: string, columns: list<string>, rows: list<list<string|int|float>>, totals: list<string|int|float>|null, right: list<int>}>
     */
    public function sections(): array
    {
        return $this->sections;
    }
}
