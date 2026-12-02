<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $term->name }} at a glance</title>
    {{-- dompdf: CSS 2.1 only, tables for layout. One A4 page for board and PTA executive meetings. --}}
    <style>
        @page { margin: 12mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #18181b; }
        .header { width: 100%; border-bottom: 2px solid {{ $school->primary_colour ?? '#0A7D3C' }}; padding-bottom: 5px; margin-bottom: 10px; }
        .header td { vertical-align: middle; }
        .logo { height: 36px; }
        .school { font-size: 13pt; font-weight: bold; }
        .meta { color: #52525b; font-size: 8pt; }
        .title { font-size: 12pt; font-weight: bold; text-align: right; }
        table.kpis { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px 10px; }
        table.kpis td { border: 1px solid #e4e4e7; border-radius: 4px; padding: 7px 8px; width: 25%; vertical-align: top; }
        .label { color: #52525b; font-size: 7.5pt; }
        .value { font-size: 14pt; font-weight: bold; margin-top: 2px; }
        .sub { color: #71717a; font-size: 7pt; }
        h2 { font-size: 9.5pt; margin: 10px 0 4px; }
        table.grid { width: 100%; border-collapse: collapse; }
        table.grid th { background: #f4f4f5; font-size: 7.5pt; text-align: left; padding: 3px 5px; border-bottom: 1px solid #d4d4d8; }
        table.grid td { padding: 3px 5px; border-bottom: 1px solid #f4f4f5; }
        .r { text-align: right; }
        .bar { height: 6px; background: #2a78d6; }
        .track { background: #f4f4f5; width: 100%; }
        .cols { width: 100%; border-collapse: collapse; }
        .cols > tbody > tr > td { vertical-align: top; width: 50%; padding: 0; }
        .cols > tbody > tr > td:first-child { padding-right: 8px; }
        .cols > tbody > tr > td:last-child { padding-left: 8px; }
        .low { color: #b91c1c; font-weight: bold; }
        .footer { margin-top: 10px; font-size: 7pt; color: #71717a; }
    </style>
</head>
<body>
@php
    use App\Support\Analytics\Figure;
    $a = $o['attendance'];
    $p = $o['pupils'];
@endphp
<table class="header">
    <tr>
        @if ($logo)<td style="width: 46px"><img src="{{ $logo }}" class="logo" alt=""></td>@endif
        <td>
            <div class="school">{{ $school->name }}</div>
            <div class="meta">{{ $term->name }}, {{ $term->academicYear->name }} · {{ $term->starts_on->format('j M') }} – {{ $term->ends_on->format('j M Y') }}</div>
        </td>
        <td class="title">Term at a glance</td>
    </tr>
</table>

<table class="kpis">
    <tr>
        <td><div class="label">Pupils on roll</div><div class="value">{{ number_format($p['now']) }}</div><div class="sub">{{ $p['joined'] }} joined, {{ $p['left'] }} left this term</div></td>
        <td><div class="label">Attendance</div><div class="value">{{ Figure::format($a['term'], 'percent') }}</div><div class="sub">Present or late, of every mark made</div></td>
        <td><div class="label">Average score</div><div class="value">{{ Figure::format($results['average'], 'score') }}</div><div class="sub">{{ $results['count'] ? Figure::format($results['pass'], 'percent').' of results 50 or more' : 'Results not compiled yet' }}</div></td>
        @if ($fees)
            <td><div class="label">Fees: bills paid</div><div class="value">{{ Figure::format($fees['rate'], 'percent') }}</div><div class="sub">{{ Figure::format($fees['collected'], 'money') }} in · {{ Figure::format($fees['owing'], 'money') }} owed</div></td>
        @else
            <td><div class="label">Applications this year</div><div class="value">{{ number_format($people['received']) }}</div><div class="sub">{{ $people['admitted'] }} admitted so far</div></td>
        @endif
    </tr>
</table>

<table class="cols">
    <tr>
        <td>
            <h2>Attendance by class</h2>
            <table class="grid">
                <thead><tr><th>Class</th><th class="r">Attendance</th><th class="r">Registers not taken</th></tr></thead>
                <tbody>
                    @forelse ($classes as $c)
                        <tr><td>{{ $c['stream'] }}</td><td class="r">{{ Figure::format($c['rate'], 'percent') }}</td><td class="r">{{ $c['missing'] }}</td></tr>
                    @empty
                        <tr><td colspan="3">No classes with pupils on roll.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
        <td>
            <h2>Results by subject</h2>
            <table class="grid">
                <thead><tr><th>Subject</th><th class="r">Average</th><th class="r">Pass rate</th></tr></thead>
                <tbody>
                    @forelse ($results['subjects'] as $s)
                        <tr><td>{{ $s['label'] }}</td><td class="r">{{ Figure::format($s['average'], 'score') }}</td><td class="r {{ ($s['pass'] ?? 100) < 50 ? 'low' : '' }}">{{ Figure::format($s['pass'], 'percent') }}</td></tr>
                    @empty
                        <tr><td colspan="3">Results appear once they are compiled.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </td>
    </tr>
</table>

<table class="cols">
    <tr>
        <td>
            @if ($fees)
                <h2>Fees</h2>
                <table class="grid">
                    <tbody>
                        <tr><td>Billed this term</td><td class="r">{{ Figure::format($fees['billed'], 'money') }}</td></tr>
                        <tr><td>Paid against this term's bills</td><td class="r">{{ Figure::format($fees['paid'], 'money') }}</td></tr>
                        <tr><td>Money in this term</td><td class="r">{{ Figure::format($fees['collected'], 'money') }}</td></tr>
                        <tr><td>Owed now ({{ $fees['debtors'] }} pupils)</td><td class="r">{{ Figure::format($fees['owing'], 'money') }}</td></tr>
                    </tbody>
                </table>
            @endif
            <h2>Admissions this year</h2>
            <table class="grid">
                <tbody>
                    @foreach ($people['applications'] as $row)
                        @if ($row['count'] > 0)<tr><td>{{ $row['label'] }}</td><td class="r">{{ $row['count'] }}</td></tr>@endif
                    @endforeach
                    <tr><td><b>All applications</b></td><td class="r"><b>{{ $people['received'] }}</b></td></tr>
                </tbody>
            </table>
        </td>
        <td>
            <h2>PTA meetings</h2>
            <table class="grid">
                <thead><tr><th>Meeting</th><th class="r">Booked</th><th class="r">Came</th></tr></thead>
                <tbody>
                    @forelse ($people['meetings'] as $m)
                        <tr><td>{{ $m['title'] }}<br><span class="sub">{{ $m['when'] }}</span></td><td class="r">{{ $m['booked'] + $m['walk_ins'] }}</td><td class="r">{{ $m['past'] ? Figure::format($m['turnout'], 'percent') : 'To come' }}</td></tr>
                    @empty
                        <tr><td colspan="3">No PTA meeting this term.</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($results['falling'] !== [])
                <h2>Pupils whose average fell 10 points or more</h2>
                <p>{{ count($results['falling']) }} pupils. The list is on Analytics → Results.</p>
            @endif
        </td>
    </tr>
</table>

<p class="footer">Figures to {{ today()->toImmutable()->min($term->ends_on)->format('j M Y') }}. Printed {{ $printedAt->format('j M Y, H:i') }} from Orange Tree. Attendance counts present or late of every mark made; a result of 50 or more out of 100 is a pass.</p>
</body>
</html>
