<?php

namespace App\Livewire\Timetable;

use App\Actions\Timetable\CopyTimetable;
use App\Actions\Timetable\FindClashes;
use App\Actions\Timetable\PlaceLesson;
use App\Actions\Timetable\PublishTimetable;
use App\Actions\Timetable\TimetableRules;
use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\BellPeriod;
use App\Models\Staff;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\Timetable;
use App\Models\TimetableLesson;
use App\Models\User;
use App\Support\Timetable\StreamWeek;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Timetable → Build (step 3): a stream's week. Choose a subject from the list, then click the
 * periods to put it in. A period where its teacher is teaching another class is shown and
 * refused. SHS electives can be added to a period that already has one (an elective block).
 *
 * @property-read Collection<int, Term> $terms
 * @property-read Term|null $term
 * @property-read Timetable|null $timetable
 * @property-read Collection<int, Stream> $streams
 * @property-read Stream|null $currentStream
 * @property-read StreamWeek|null $week
 * @property-read list<array{teacher: Staff, weekday: int, first: TimetableLesson, second: TimetableLesson}> $clashes
 */
#[Title('Build the timetable')]
class Builder extends Component
{
    #[Url(as: 'term')]
    public string $termId = '';

    #[Url(as: 'stream')]
    public string $streamId = '';

    public ?int $subjectId = null;

    public bool $addToBlock = false;

    public string $venue = '';

    public string $copyFromId = '';

    public function mount(): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
        if ($this->term === null) {
            $this->termId = (string) (Term::current()->value('id') ?? $this->terms->first()->id ?? '');
        }
        if ($this->currentStream === null) {
            $this->streamId = (string) ($this->streams->first()->id ?? '');
        }
    }

    /**
     * @return Collection<int, Term>
     */
    #[Computed]
    public function terms(): Collection
    {
        $year = AcademicYear::current()->first();

        return $year === null ? new Collection : Term::where('academic_year_id', $year->id)->orderBy('starts_on')->get();
    }

    #[Computed]
    public function term(): ?Term
    {
        return $this->termId === '' ? null : Term::find((int) $this->termId);
    }

    #[Computed]
    public function timetable(): ?Timetable
    {
        return $this->term === null ? null : TimetableRules::forTerm($this->term)->load('term');
    }

    /**
     * @return Collection<int, Stream>
     */
    #[Computed]
    public function streams(): Collection
    {
        return Stream::query()->select('streams.*')->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->with('schoolClass')->orderBy('school_classes.sequence')->orderBy('streams.name')->get();
    }

    #[Computed]
    public function currentStream(): ?Stream
    {
        return $this->streamId === '' ? null : $this->streams->firstWhere('id', (int) $this->streamId);
    }

    #[Computed]
    public function week(): ?StreamWeek
    {
        return $this->timetable === null || $this->currentStream === null ? null : StreamWeek::for($this->timetable, $this->currentStream, $this->subjectId);
    }

    /**
     * @return list<array{teacher: Staff, weekday: int, first: TimetableLesson, second: TimetableLesson}>
     */
    #[Computed]
    public function clashes(): array
    {
        return $this->timetable === null ? [] : app(FindClashes::class)->handle($this->timetable);
    }

    /**
     * Other terms of the year with lessons, to copy from.
     *
     * @return Collection<int, Term>
     */
    public function copyableTerms(): Collection
    {
        $withLessons = Timetable::whereHas('lessons')->pluck('term_id')->all();

        return Term::whereIn('id', $withLessons)->whereKeyNot((int) $this->termId)->orderByDesc('starts_on')->get();
    }

    public function updatedStreamId(): void
    {
        $this->subjectId = null;
        $this->addToBlock = false;
        $this->forgetWeek();
    }

    public function updatedTermId(): void
    {
        unset($this->term, $this->timetable);
        $this->forgetWeek();
    }

    public function choose(int $subjectId): void
    {
        $this->subjectId = $this->subjectId === $subjectId ? null : $subjectId;
        unset($this->week);
    }

    public function place(int $weekday, int $periodId, PlaceLesson $place): void
    {
        if ($this->timetable === null || $this->currentStream === null || $this->subjectId === null) {
            Flux::toast(text: __('Choose a subject first, then click the periods to put it in.'));

            return;
        }
        try {
            $result = $place->handle($this->user(), $this->timetable, $this->currentStream, $weekday, BellPeriod::findOrFail($periodId),
                Subject::findOrFail($this->subjectId), $this->addToBlock, $this->venue);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return;
        }
        foreach ($result['warnings'] as $warning) {
            Flux::toast(variant: 'warning', text: $warning);
        }
        $this->forgetWeek();
    }

    public function remove(int $lessonId, PlaceLesson $place): void
    {
        $place->remove($this->user(), TimetableLesson::where('timetable_id', $this->timetable?->id)->findOrFail($lessonId));
        $this->forgetWeek();
    }

    public function clearStream(PlaceLesson $place): void
    {
        if ($this->timetable === null || $this->currentStream === null) {
            return;
        }
        $removed = $place->clearStream($this->user(), $this->timetable, $this->currentStream);
        $this->forgetWeek();
        Flux::toast(text: trans_choice(':count lesson removed.|:count lessons removed.', $removed));
    }

    public function copy(CopyTimetable $copy): void
    {
        $from = Term::find((int) $this->copyFromId);
        $fromTimetable = $from === null ? null : Timetable::where('term_id', $from->id)->first();
        if ($fromTimetable === null || $this->timetable === null) {
            return;
        }
        try {
            $count = $copy->handle($this->user(), $fromTimetable, $this->timetable);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->forgetWeek();
        Flux::toast(variant: 'success', text: trans_choice(':count lesson copied. Check the clashes list.|:count lessons copied. Check the clashes list.', $count));
    }

    public function publish(PublishTimetable $publish): void
    {
        if ($this->timetable === null) {
            return;
        }
        try {
            $publish->handle($this->user(), $this->timetable);
        } catch (ValidationException $e) {
            Flux::toast(variant: 'danger', text: (string) collect($e->errors())->flatten()->first());

            return;
        }
        unset($this->timetable);
        Flux::toast(variant: 'success', text: __('Published. Teachers and parents can see it now; every change from here is logged.'));
    }

    private function forgetWeek(): void
    {
        unset($this->currentStream, $this->week, $this->clashes);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.timetable.builder');
    }
}
