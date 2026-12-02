<?php

namespace App\Livewire\Analytics;

use App\Actions\Analytics\AttendanceFigures;
use App\Actions\Timetable\TimetableAccess;
use App\Models\AcademicYear;
use App\Models\AttendanceSession;
use App\Models\ClassTeacherAssignment;
use App\Models\Stream;
use App\Models\Term;
use App\Models\TermResult;
use App\Models\User;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Analytics\Figure;
use App\Support\Settings\SchoolSettings;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * A class teacher's own class on the dashboard (Sprint 13, step 6; Obed's choice A): this
 * term's attendance by week, today's register, the pupils below the school's line, and the
 * class's results once compiled. Only their own class; never other classes or teachers.
 */
#[Lazy]
class MyClass extends Component
{
    /**
     * The streams this person is class teacher of this year.
     *
     * @return Collection<int, Stream>
     */
    public static function streamsFor(User $user): Collection
    {
        $staff = TimetableAccess::staffFor($user);
        $year = AcademicYear::current()->first();
        if ($staff === null || $year === null) {
            return collect();
        }

        return Stream::with('schoolClass')->whereIn('id', ClassTeacherAssignment::where(['academic_year_id' => $year->id, 'staff_id' => $staff->id])->select('stream_id'))
            ->get()->toBase();
    }

    /**
     * @return list<array{stream: string, weeks: list<float|null>, rate: float|null, taken: bool, below: list<array{name: string, rate: float}>, average: float|null}>
     */
    public function panels(): array
    {
        $user = Auth::user();
        $term = Term::current()->first();
        if (! $user instanceof User || $term === null) {
            return [];
        }
        $line = (int) SchoolSettings::for(app(CurrentSchool::class)->require())->get('persistent_absence_below');
        $f = app(AttendanceFigures::class);

        $panels = [];
        foreach (self::streamsFor($user) as $stream) {
            $panels[] = AnalyticsCache::remember("myclass:{$term->id}:{$stream->id}", function () use ($f, $term, $stream, $line): array {
                $weeks = $f->weekly($term, null, $stream->id);
                $pupils = $f->byPupil($term, null, $stream->id);
                $below = array_values(array_filter($pupils, fn ($p) => $p['rate'] < $line));
                usort($below, fn ($a, $b) => $a['rate'] <=> $b['rate']);
                $average = TermResult::where(['term_id' => $term->id, 'stream_id' => $stream->id])->whereNotNull('total')->avg('total');

                return [
                    'stream' => $stream->full_name,
                    'weeks' => array_column($weeks, 'rate'),
                    'rate' => Figure::rate(array_sum(array_column($weeks, 'present')), array_sum(array_column($weeks, 'total'))),
                    'below' => array_map(fn ($p) => ['name' => $p['name'], 'rate' => $p['rate']], $below),
                    'average' => $average === null ? null : round((float) $average, 1),
                ];
            })['data'] + ['taken' => AttendanceSession::where('stream_id', $stream->id)->whereDate('date', today())->whereNotNull('taken_at')->exists()];
        }

        return $panels;
    }

    public function line(): int
    {
        return (int) SchoolSettings::for(app(CurrentSchool::class)->require())->get('persistent_absence_below');
    }

    public function placeholder(): string
    {
        return '<div class="h-40 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800" aria-busy="true"></div>';
    }

    public function render(): View
    {
        return view('livewire.analytics.my-class', ['panels' => $this->panels()]);
    }
}
