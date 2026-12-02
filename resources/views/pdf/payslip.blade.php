<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslips {{ $run->name() }}</title>
    {{-- dompdf: CSS 2.1 only, tables for layout. One payslip per A4 page. --}}
    <style>
        @page { margin: 14mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #18181b; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header { width: 100%; border-bottom: 2px solid {{ $school->primary_colour ?? '#0A7D3C' }}; padding-bottom: 6px; margin-bottom: 12px; }
        .header td { vertical-align: middle; }
        .logo { height: 38px; }
        .school { font-size: 13pt; font-weight: bold; }
        .meta { color: #52525b; font-size: 8pt; }
        .title { font-size: 13pt; font-weight: bold; text-align: right; }
        table.who { width: 100%; margin-bottom: 12px; border-collapse: collapse; }
        table.who td { padding: 2px 0; vertical-align: top; width: 25%; }
        .label { color: #71717a; font-size: 7.5pt; }
        table.cols { width: 100%; border-collapse: collapse; }
        table.cols > tbody > tr > td { vertical-align: top; width: 50%; padding: 0; }
        table.cols > tbody > tr > td:first-child { padding-right: 10px; }
        table.cols > tbody > tr > td:last-child { padding-left: 10px; }
        table.lines { width: 100%; border-collapse: collapse; }
        table.lines th { background: #f4f4f5; text-align: left; font-size: 8pt; padding: 4px 6px; border-bottom: 1px solid #d4d4d8; }
        table.lines td { padding: 4px 6px; border-bottom: 1px solid #f4f4f5; }
        table.lines tr.total td { font-weight: bold; border-top: 1px solid #a1a1aa; border-bottom: none; }
        .r { text-align: right; }
        .net { margin-top: 14px; padding: 10px 12px; border: 2px solid #18181b; font-size: 12pt; font-weight: bold; }
        .net span { float: right; }
        table.small { width: 100%; margin-top: 12px; border-collapse: collapse; font-size: 8pt; }
        table.small td { padding: 2px 0; color: #3f3f46; }
        .footer { margin-top: 14px; font-size: 7pt; color: #71717a; }
    </style>
</head>
<body>
@php
    $m = fn (int|float|null $p) => 'GH₵'.number_format(((int) $p) / 100, 2);
@endphp
@foreach ($slips as $slip)
    @php
        $s = $slip->snapshot;
        $pays = $slip->lines->where('kind', 'pay');
        $off = $slip->lines->whereIn('kind', ['deduction', 'loan']);
        $y = $ytd[$slip->id] ?? null;
    @endphp
    <div class="page">
        <table class="header">
            <tr>
                @if ($logo)<td style="width: 48px"><img src="{{ $logo }}" class="logo" alt=""></td>@endif
                <td>
                    <div class="school">{{ $school->name }}</div>
                    <div class="meta">Payslip for {{ $run->name() }}@if (! $run->status->locked()) (draft, not approved)@endif</div>
                </td>
                <td class="title">{{ $s['name'] }}</td>
            </tr>
        </table>

        <table class="who">
            <tr>
                <td><div class="label">Staff number</div>{{ $s['staff_number'] ?: '—' }}</td>
                <td><div class="label">Job</div>{{ $s['job_title'] ?: '—' }}</td>
                <td><div class="label">Department</div>{{ $s['department'] ?: '—' }}</td>
                <td><div class="label">SSNIT number</div>{{ $s['ssnit_number'] ?: '—' }}</td>
            </tr>
            <tr>
                <td><div class="label">Kind</div>{{ $s['kind'] }}</td>
                <td><div class="label">Days paid</div>{{ $slip->days_paid }} of {{ $slip->days_in_month }}</td>
                <td colspan="2"><div class="label">Paid by</div>
                    @if ($s['pay_method'] === 'bank'){{ $s['bank_name'] }}@if ($s['bank_account']), account ending {{ substr((string) $s['bank_account'], -4) }}@endif
                    @elseif ($s['pay_method'] === 'momo')Mobile money{{ $s['momo_number'] ? ', ending '.substr((string) $s['momo_number'], -4) : '' }}
                    @elseif ($s['pay_method'] === 'cash')Cash
                    @else — @endif
                </td>
            </tr>
        </table>

        <table class="cols">
            <tr>
                <td>
                    <table class="lines">
                        <thead><tr><th>Pay</th><th class="r">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($pays as $line)
                                <tr><td>{{ $line->label }}@unless ($line->taxable) <span class="label">(not taxed)</span>@endunless</td><td class="r">{{ $m($line->amount) }}</td></tr>
                            @endforeach
                            <tr class="total"><td>Gross pay</td><td class="r">{{ $m($slip->gross) }}</td></tr>
                        </tbody>
                    </table>
                </td>
                <td>
                    <table class="lines">
                        <thead><tr><th>Taken off</th><th class="r">Amount</th></tr></thead>
                        <tbody>
                            <tr><td>SSNIT (5.5% of {{ $m($slip->ssnit_base) }})</td><td class="r">{{ $m($slip->ssnit_employee) }}</td></tr>
                            <tr><td>PAYE (on {{ $m($slip->chargeable) }})</td><td class="r">{{ $m($slip->paye) }}</td></tr>
                            @foreach ($off as $line)
                                <tr><td>{{ $line->label }}</td><td class="r">{{ $m($line->amount) }}</td></tr>
                            @endforeach
                            <tr class="total"><td>Total taken off</td><td class="r">{{ $m($slip->ssnit_employee + $slip->paye + $slip->deductions) }}</td></tr>
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>

        <div class="net">Take-home pay <span>{{ $m($slip->net) }}</span></div>

        <table class="small">
            <tr>
                <td>The school also paid {{ $m($slip->ssnit_employer) }} to SSNIT for you (13%). Of the {{ $m($slip->ssnit_employee + $slip->ssnit_employer) }}, {{ $m($slip->ssnit_tier1) }} goes to SSNIT (Tier 1) and {{ $m($slip->ssnit_tier2) }} to your Tier 2 pension.</td>
            </tr>
            @foreach ($loans[$slip->id] ?? [] as $loan)
                <tr><td>{{ $loan['label'] }}: {{ $m($loan['left']) }} left to repay.</td></tr>
            @endforeach
            @if ($y && $y->gross !== null)
                <tr><td>This year so far ({{ $run->month->year }}, approved months): gross {{ $m($y->gross) }}, PAYE {{ $m($y->paye) }}, SSNIT {{ $m($y->ssnit) }}, take-home {{ $m($y->net) }}.</td></tr>
            @endif
        </table>

        <p class="footer">Printed {{ $printedAt->format('j M Y, H:i') }} from Orange Tree. Keep this payslip: it shows the tax and SSNIT taken from your pay.</p>
    </div>
@endforeach
</body>
</html>
