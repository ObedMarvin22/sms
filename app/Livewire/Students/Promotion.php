<?php

namespace App\Livewire\Students;

use App\Actions\Results\RecommendPromotions;
use App\Actions\Students\ApplyPromotions;
use App\Actions\Students\PromoteStudents;
use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\Enrolment;
use App\Models\SchoolClass;
use App\Models\Stream;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * End-of-year promotion for one stream: promote, repeat or graduate each student. Each student's
 * year average and recommendation (from the level's promotion rule) is shown and used as the
 * default; going against it is the head's call, with a reason (ApplyPromotions).
 */
#[Title('Promotion')]
class Promotion extends Component
{
    public string $fromStreamId = '';

    public string $nextYearId = '';

    /** @var array<int, array{action: string, stream_id: string}> student id => decision */
    public array $decisions = [];

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize(PermissionKey::StudentsManage->value);
        $this->nextYearId = (string) ($this->nextYears()->first()->id ?? '');
    }

    #[Computed]
    public function currentYear(): ?AcademicYear
    {
        return AcademicYear::current()->first();
    }

    /**
     * Years that start after the current one ends.
     *
     * @return Collection<int, AcademicYear>
     */
    public function nextYears(): Collection
    {
        $current = $this->currentYear();

        return $current === null ? new Collection
            : AcademicYear::where('starts_on', '>', $current->ends_on)->orderBy('starts_on')->get();
    }

    /**
     * @return array<int, string> stream id => "JHS 2A"
     */
    #[Computed]
    public function streamOptions(): array
    {
        return Stream::query()->join('school_classes', 'school_classes.id', '=', 'streams.school_class_id')
            ->orderBy('school_classes.sequence')->orderBy('streams.name')
            ->get(['streams.id', 'streams.name', 'school_classes.name as class_name'])
            ->mapWithKeys(fn (Stream $s) => [$s->id => $s->getAttribute('class_name').$s->name])
            ->all();
    }

    /**
     * Current enrolments in the chosen stream this year.
     *
     * @return Collection<int, Enrolment>
     */
    #[Computed]
    public function enrolments(): Collection
    {
        $year = $this->currentYear();

        return $year === null || $this->fromStreamId === '' ? new Collection
            : Enrolment::with('student')->current()
                ->where(['academic_year_id' => $year->id, 'stream_id' => (int) $this->fromStreamId])
                ->get()->sortBy(fn (Enrolment $e) => $e->student->last_name.' '.$e->student->first_name)->values();
    }

    /**
     * @return array<int, array{average: float|null, recommended: string, minimum: int|null}>
     */
    #[Computed]
    public function recommendations(): array
    {
        $year = $this->currentYear();
        $stream = $this->fromStreamId === '' ? null : Stream::find((int) $this->fromStreamId);

        return $year === null || $stream === null ? []
            : app(RecommendPromotions::class)->handle($stream, $year->id, array_values(array_map(intval(...), $this->enrolments()->pluck('student_id')->all())));
    }

    public function overriding(): bool
    {
        foreach ($this->decisions as $studentId => $decision) {
            $recommended = $this->recommendations[$studentId]['recommended'] ?? null;
            if (in_array($decision['action'], [PromoteStudents::PROMOTE, PromoteStudents::REPEAT], true) && $recommended !== null && $decision['action'] !== $recommended) {
                return true;
            }
        }

        return false;
    }

    public function updatedFromStreamId(): void
    {
        $this->authorize(PermissionKey::StudentsManage->value);
        unset($this->enrolments, $this->recommendations);
        $this->reason = '';

        // Default: promote to the first stream of the next class; graduate from the last class.
        $from = Stream::with('schoolClass')->find((int) $this->fromStreamId);
        $nextClass = $from === null ? null
            : SchoolClass::with('streams')->where('sequence', '>', $from->schoolClass->sequence)->orderBy('sequence')->first();
        $defaultStream = (string) ($nextClass?->streams->first()->id ?? '');

        $this->decisions = [];
        foreach ($this->enrolments() as $enrolment) {
            $repeat = ($this->recommendations[$enrolment->student_id]['recommended'] ?? null) === PromoteStudents::REPEAT;
            $this->decisions[$enrolment->student_id] = match (true) {
                $repeat => ['action' => PromoteStudents::REPEAT, 'stream_id' => $this->fromStreamId],
                $defaultStream === '' => ['action' => PromoteStudents::GRADUATE, 'stream_id' => ''],
                default => ['action' => PromoteStudents::PROMOTE, 'stream_id' => $defaultStream],
            };
        }
    }

    public function promote(ApplyPromotions $applyPromotions): void
    {
        $this->authorize(PermissionKey::StudentsManage->value);
        $this->resetErrorBag();

        try {
            $count = $applyPromotions->handle(
                auth()->user(),
                Stream::findOrFail((int) $this->fromStreamId),
                $this->currentYear() ?? abort(404),
                AcademicYear::findOrFail((int) $this->nextYearId),
                $this->decisions,
                $this->reason,
            );
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $this->decisions = [];
        $this->reason = '';
        unset($this->enrolments, $this->recommendations);
        Flux::toast(variant: 'success', text: __(':count students processed.', ['count' => $count]));
    }

    public function render(): View
    {
        return view('livewire.students.promotion');
    }
}
