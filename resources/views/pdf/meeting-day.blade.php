<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $meeting->title }}</title>
    {{-- dompdf understands basic CSS 2.1 only. One A4 page per teacher. --}}
    <style>
        @page { margin: 12mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #18181b; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header { width: 100%; border-bottom: 2px solid {{ $school->primary_colour ?? '#0A7D3C' }}; padding-bottom: 5px; margin-bottom: 10px; }
        .header td { vertical-align: middle; }
        .logo { height: 34px; }
        .school { font-size: 12pt; font-weight: bold; }
        .meta { color: #52525b; font-size: 8pt; }
        .title { font-size: 12pt; font-weight: bold; text-align: right; }
        table.list { width: 100%; border-collapse: collapse; }
        table.list th { background: #f4f4f5; font-size: 8pt; text-align: left; padding: 4px 6px; border: 1px solid #d4d4d8; }
        table.list td { border: 1px solid #e4e4e7; padding: 5px 6px; vertical-align: top; }
        td.time { width: 70px; color: #52525b; white-space: nowrap; }
        td.tick { width: 34px; text-align: center; }
        .box { display: inline-block; width: 11px; height: 11px; border: 1px solid #71717a; }
        .muted { color: #71717a; }
        .small { font-size: 7.5pt; }
        tr.off td { background: #fafafa; color: #a1a1aa; }
        .footer { margin-top: 8px; font-size: 7.5pt; color: #71717a; }
    </style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page">
        <table class="header">
            <tr>
                @if ($logo)<td style="width: 44px"><img src="{{ $logo }}" class="logo" alt=""></td>@endif
                <td>
                    <div class="school">{{ $school->name }}</div>
                    <div class="meta">{{ $meeting->title }}, {{ $meeting->when() }} · printed {{ now()->format('j M Y, H:i') }}</div>
                </td>
                <td class="title">{{ $page['staff']->full_name }}@if ($page['location'])<div class="meta">{{ $page['location'] }}</div>@endif</td>
            </tr>
        </table>

        <table class="list">
            <thead><tr><th>Time</th><th>Pupil</th><th>Family</th><th>About</th><th>Came</th></tr></thead>
            <tbody>
                @foreach ($page['rows'] as $row)
                    @php($b = $row['booking'])
                    <tr @class(['off' => $row['state'] === 'blocked'])>
                        <td class="time">{{ $row['start'] }}–{{ $row['end'] }}</td>
                        @if ($b)
                            <td><b>{{ $b->student->full_name }}</b><br><span class="small muted">{{ $b->student->currentEnrolment?->stream?->full_name }}</span></td>
                            <td>{{ $b->familyName() }}@if ($b->guardian_id === null) <span class="small muted">(walk-in)</span>@endif</td>
                            <td class="small">{{ $b->topic }}</td>
                            <td class="tick">@if ($b->attended_at)&#10003;@else<span class="box"></span>@endif</td>
                        @elseif ($row['state'] === 'blocked')
                            <td colspan="4">Not available</td>
                        @else
                            <td class="muted">Free</td><td></td><td></td><td class="tick"><span class="box"></span></td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
        @php($booked = collect($page['rows'])->where('state', 'booked')->count())
        <p class="footer">{{ $booked }} {{ $booked === 1 ? 'family' : 'families' }} booked. Write any walk-in family in a free row.</p>
    </div>
@endforeach
</body>
</html>
