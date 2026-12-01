<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $school->name }} timetable</title>
    {{-- dompdf understands basic CSS 2.1 only: no Tailwind, no flexbox. One page per class or teacher. --}}
    <style>
        @page { margin: 10mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #18181b; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .header { width: 100%; border-bottom: 2px solid {{ $school->primary_colour ?? '#0A7D3C' }}; padding-bottom: 5px; margin-bottom: 8px; }
        .header td { vertical-align: middle; }
        .logo { height: 34px; }
        .school { font-size: 12pt; font-weight: bold; }
        .meta { color: #52525b; font-size: 8pt; }
        .title { font-size: 13pt; font-weight: bold; text-align: right; }
        table.grid { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.grid th { background: #f4f4f5; font-size: 8pt; text-align: left; padding: 4px; border: 1px solid #d4d4d8; }
        table.grid td { border: 1px solid #e4e4e7; padding: 2px 4px; vertical-align: top; height: 26px; }
        td.time { width: 70px; color: #52525b; }
        tr.break td { height: auto; background: #fafafa; color: #71717a; text-align: center; font-size: 7pt; padding: 2px; }
        .subject { font-weight: bold; }
        .who { color: #52525b; font-size: 7pt; }
        .lesson { margin-bottom: 1px; line-height: 1.2; }
        .block .lesson { font-size: 6pt; line-height: 1.15; }
        table.pairs { width: 100%; border-collapse: collapse; }
        table.pairs td { border: none; padding: 0 2px 1px 0; height: auto; font-size: 6pt; line-height: 1.15; width: 50%; }
        .key { margin-top: 4px; font-size: 6.5pt; color: #52525b; }
        .footer { margin-top: 6px; font-size: 7pt; color: #71717a; }
        td.day { width: 20%; }
    </style>
</head>
<body>
@php($days = \App\Models\TimetableLesson::DAYS)
@php($header = function (string $title) use ($school, $logo, $timetable) {
    return view('pdf.partials.timetable-header', compact('school', 'logo', 'timetable', 'title'))->render();
})

@foreach ($classes as $i => $week)
    <div class="page">
        {!! $header($streams[$i]->full_name) !!}
        @if ($week->rows->isEmpty())
            <p>No school day is set up for this class.</p>
        @else
            <table class="grid">
                <thead><tr><th class="time">Time</th>@foreach ($days as $name)<th>{{ $name }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($week->rows as $row)
                        @if ($row->kind !== \App\Enums\PeriodKind::Lesson)
                            <tr class="break"><td>{{ $row->times() }}</td><td colspan="5">{{ $row->label }}</td></tr>
                        @else
                            <tr>
                                <td class="time"><b>{{ $row->label }}</b><br>{{ $row->times() }}</td>
                                @foreach ($days as $day => $name)
                                    @php($cell = $week->cells[$day][$row->id] ?? [])
                                    @if (count($cell) > 2)
                                        {{-- A big elective block: two to a row, so a class still fits one page. --}}
                                        <td class="block">
                                            <table class="pairs">
                                                @foreach (array_chunk($cell, 2) as $pair)
                                                    <tr>
                                                        @foreach ($pair as $lesson)
                                                            <td><span class="subject">{{ $lesson['subject']->code ?? $lesson['subject']->name }}</span> <span class="who">{{ $lesson['teacher'] ? mb_substr($lesson['teacher']->first_name, 0, 1).'. '.$lesson['teacher']->last_name : '' }}</span></td>
                                                        @endforeach
                                                    </tr>
                                                @endforeach
                                            </table>
                                        </td>
                                    @else
                                        <td class="{{ count($cell) > 1 ? 'block' : '' }}">
                                            @foreach ($cell as $lesson)
                                                @if (count($cell) > 1)
                                                    <div class="lesson"><span class="subject">{{ $lesson['subject']->name }}</span> <span class="who">{{ $lesson['teacher'] ? mb_substr($lesson['teacher']->first_name, 0, 1).'. '.$lesson['teacher']->last_name : '' }}</span></div>
                                                @else
                                                    <div class="lesson"><span class="subject">{{ $lesson['subject']->name }}</span><br><span class="who">{{ $lesson['teacher']?->full_name ?? '' }}{{ $lesson['venue'] ? ' · '.$lesson['venue'] : '' }}</span></div>
                                                @endif
                                            @endforeach
                                        </td>
                                    @endif
                                @endforeach
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
            @php($blocks = collect($week->cells)->flatMap(fn ($day) => collect($day)->filter(fn ($c) => count($c) > 2))->flatten(1)->map(fn ($l) => $l['subject'])->unique('id')->filter(fn ($s) => $s->code))
            @if ($blocks->isNotEmpty())
                <div class="key">Electives: {{ $blocks->sortBy('code')->map(fn ($s) => $s->code.' '.$s->name)->implode(' · ') }}</div>
            @endif
        @endif
    </div>
@endforeach

@foreach ($teachers as $week)
    <div class="page">
        {!! $header($week->teacher->full_name.' ('.$week->count().' lessons a week)') !!}
        <table class="grid">
            <thead><tr>@foreach ($days as $name)<th>{{ $name }}</th>@endforeach</tr></thead>
            <tbody>
                <tr>
                    @foreach ($days as $day => $name)
                        <td class="day">
                            @forelse ($week->days[$day] as $lesson)
                                <div class="lesson"><b>{{ substr($lesson->period->starts_at, 0, 5) }}–{{ substr($lesson->period->ends_at, 0, 5) }}</b><br><span class="subject">{{ $lesson->subject->name }}</span>, {{ $lesson->stream->full_name }}{{ $lesson->venue ? ' · '.$lesson->venue : '' }}</div>
                            @empty
                                <span class="who">No lessons</span>
                            @endforelse
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    </div>
@endforeach
</body>
</html>
