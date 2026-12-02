<?php

namespace App\Http\Controllers;

use App\Enums\StaffStatus;
use App\Models\Staff;
use App\Support\Reports\ReportExport;
use App\Support\Reports\ReportTable;
use App\Support\Tenancy\CurrentSchool;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staff list as an Excel workbook (Sprint 14, step 6), for staff who manage HR. Employment
 * details only: private details never leave the app in a download.
 */
class StaffListController extends Controller
{
    public function __invoke(CurrentSchool $currentSchool): Response
    {
        $staff = Staff::where('status', StaffStatus::Active->value)->orderBy('first_name')->orderBy('last_name')->get();
        $table = (new ReportTable('Staff list', ['Working here on '.today()->format('j M Y')]))
            ->section('Staff', ['Name', 'Staff number', 'Kind', 'Job title', 'Department', 'Grade', 'Started', 'Probation ends', 'Contract ends', 'Phone', 'Email'],
                array_values($staff->map(fn (Staff $s) => [
                    $s->full_name, (string) $s->staff_number, $s->kind->label(), (string) $s->job_title, (string) $s->department, (string) $s->grade,
                    (string) $s->employed_on?->format('j M Y'), (string) $s->probation_ends_on?->format('j M Y'), (string) $s->contract_ends_on?->format('j M Y'),
                    (string) $s->phone, (string) $s->email,
                ])->all()));

        return ReportExport::download($table, $currentSchool->require(), 'xlsx');
    }
}
