<?php

namespace App\Livewire\Timetable;

use App\Actions\Timetable\TimetableAccess;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\User;
use App\Support\Timetable\StreamWeek;
use App\Support\Timetable\TeacherWeek;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Timetable → View (step 4): my week as a teacher, a class's week, or (for staff who build the
 * timetable) any teacher's week. Teachers see it once it is published.
 *
 * @property-read Timetable|null $timetable
 * @property-read Staff|null $me
 * @property-read Collection<int, Stream> $streams
 * @property-read Collection<int, Staff> $teachers
 * @property-read StreamWeek|null $classWeek
 * @property-read TeacherWeek|null $teacherWeek
 */
#[Title('Timetable')]
class View extends Component
{
    #[Url]
    public string $show = 'mine';

    #[Url(as: 'stream')]
    public string $streamId = '';

    #[Url(as: 'teacher')]
    public string $teacherId = '';

    public function mount(): void
    {
        abort_if($this->me === null && ! TimetableAccess::canManage($this->user()), 403);
        if ($this->show === 'mine' && $this->me === null) {
            $this->show = 'class';
        }
        if ($this->show === 'teacher' && ! $this->canManage()) {
            $this->show = 'mine';
        }
        if ($this->streamId === '' || ! in_array((int) $this->streamId, TimetableAccess::streamIds($this->user()), true)) {
            $this->streamId = (string) ($this->streams->first()->id ?? '');
        }
    }

    public function canManage(): bool
    {
        return TimetableAccess::canManage($this->user());
    }

    #[Computed]
    public function me(): ?Staff
    {
        return TimetableAccess::staffFor($this->user());
    }

    #[Computed]
    public function timetable(): ?Timetable
    {
        $term = Term::current()->first();

        return $term === null ? null : TimetableAccess::timetableFor($this->user(), $term);
    }

    /**
     * @return Collection<int, Stream>
     */
    #[Computed]
    public function streams(): Collection
    {
        return Stream::query()->select('streams.*')->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->whereIn('streams.id', TimetableAccess::streamIds($this->user()))
            ->with('schoolClass')->orderBy('school_classes.sequence')->orderBy('streams.name')->get();
    }

    /**
     * @return Collection<int, Staff>
     */
    #[Computed]
    public function teachers(): Collection
    {
        return $this->canManage() ? Staff::whereHas('teachingAssignments')->orderBy('first_name')->get() : new Collection;
    }

    #[Computed]
    public function classWeek(): ?StreamWeek
    {
        $stream = $this->streams->firstWhere('id', (int) $this->streamId);

        return $this->timetable === null || $stream === null ? null : StreamWeek::for($this->timetable, $stream);
    }

    #[Computed]
    public function teacherWeek(): ?TeacherWeek
    {
        $teacher = match ($this->show) {
            'mine' => $this->me,
            'teacher' => $this->teachers->firstWhere('id', (int) $this->teacherId) ?? $this->teachers->first(),
            default => null,
        };

        return $this->timetable === null || $teacher === null ? null : TeacherWeek::for($this->timetable, $teacher);
    }

    public function updated(): void
    {
        unset($this->classWeek, $this->teacherWeek);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): ViewContract
    {
        return view('livewire.timetable.view');
    }
}
