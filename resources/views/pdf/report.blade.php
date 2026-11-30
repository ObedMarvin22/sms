<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->title }}</title>
    {{-- dompdf understands basic CSS 2.1 only: no Tailwind, no flexbox. --}}
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5pt; color: #18181b; }
        .header { width: 100%; border-bottom: 2px solid {{ $school->primary_colour ?? '#0A7D3C' }}; padding-bottom: 6px; margin-bottom: 10px; }
        .header td { vertical-align: middle; }
        .logo { height: 40px; }
        .school { font-size: 13pt; font-weight: bold; }
        .meta { color: #52525b; font-size: 8pt; }
        .title { font-size: 12pt; font-weight: bold; text-align: right; }
        .filters { color: #52525b; margin-bottom: 10px; }
        h2 { font-size: 10pt; margin: 14px 0 4px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { text-align: left; font-size: 7.5pt; color: #52525b; border-bottom: 1px solid #a1a1aa; padding: 4px 3px; }
        table.data td { padding: 3px; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
        table.data tr.total td { font-weight: bold; border-top: 1.5px solid #18181b; border-bottom: none; }
        .right { text-align: right; }
        .footer { margin-top: 14px; font-size: 7.5pt; color: #71717a; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            @if ($logo)<td style="width: 50px"><img src="{{ $logo }}" class="logo" alt=""></td>@endif
            <td>
                <div class="school">{{ $school->name }}</div>
                <div class="meta">{{ collect([$school->address, $school->phone, $school->email])->filter()->implode(', ') }}</div>
            </td>
            <td class="title">{{ $report->title }}</td>
        </tr>
    </table>

    @if ($report->filters !== [])
        <div class="filters">{{ implode(' · ', $report->filters) }}</div>
    @endif

    @foreach ($report->sections() as $section)
        <h2>{{ $section['title'] }}</h2>
        <table class="data">
            <thead>
                <tr>
                    @foreach ($section['columns'] as $i => $column)
                        <th class="{{ in_array($i, $section['right'], true) ? 'right' : '' }}">{{ $column }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($section['rows'] as $row)
                    <tr>
                        @foreach ($row as $i => $cell)
                            <td class="{{ in_array($i, $section['right'], true) ? 'right' : '' }}">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($section['columns']) }}">Nothing in this period.</td></tr>
                @endforelse
                @if ($section['totals'] !== null)
                    <tr class="total">
                        @foreach ($section['totals'] as $i => $cell)
                            <td class="{{ in_array($i, $section['right'], true) ? 'right' : '' }}">{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    <div class="footer">Printed {{ $printedAt->format('j M Y H:i') }}. Amounts in Ghana cedis.</div>
</body>
</html>
