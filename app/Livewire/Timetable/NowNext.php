<?php

namespace App\Livewire\Timetable;

use App\Actions\Timetable\TimetableAccess;
use App\Models\Term;
use App\Models\TimetableLesson;
use App\Models\User;
use App\Support\Timetable\TeacherWeek;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * "Now and next" on a teacher's dashboard (step 4): the lesson going on, the next one, and the
 * rest of today, from the published timetable. Loaded after the page so the dashboard opens at
 * once; nothing shows for someone with no lessons.
 *
 * @property-read array{today: list<TimetableLesson>, now: TimetableLesson|null, next: TimetableLesson|null}|null $day
 */
#[Lazy]
class NowNext extends Component
{
    /**
     * @return array{today: list<TimetableLesson>, now: TimetableLesson|null, next: TimetableLesson|null}|null
     */
    #[Computed]
    public function day(): ?array
    {
        $user = Auth::user();
        $term = Term::current()->first();
        $staff = $user instanceof User ? TimetableAccess::staffFor($user) : null;
        $timetable = $staff === null || $term === null ? null : TimetableAccess::timetableFor($user, $term);
        if ($timetable === null || ! $timetable->isPublished()) {
            return null;
        }

        $week = TeacherWeek::for($timetable, $staff);

        return $week->count() === 0 ? null : $week->at(CarbonImmutable::now());
    }

    public function placeholder(): string
    {
        return '<div class="h-24 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800" aria-hidden="true"></div>';
    }

    public function render(): View
    {
        return view('livewire.timetable.now-next');
    }
}
