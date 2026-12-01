<table class="header">
    <tr>
        @if ($logo)<td style="width: 44px"><img src="{{ $logo }}" class="logo" alt=""></td>@endif
        <td>
            <div class="school">{{ $school->name }}</div>
            <div class="meta">{{ $timetable->term->name }} timetable{{ $timetable->isPublished() ? '' : ' (draft)' }} · printed {{ now()->format('j M Y') }}</div>
        </td>
        <td class="title">{{ $title }}</td>
    </tr>
</table>
