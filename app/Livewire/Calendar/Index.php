<?php

namespace App\Livewire\Calendar;

use App\Actions\Calendar\SaveCalendarEvent;
use App\Enums\CalendarEventKind;
use App\Enums\PermissionKey;
use App\Models\AcademicYear;
use App\Models\CalendarEvent;
use App\Models\Term;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * School setup → Calendar: this academic year's term dates, public holidays, closures and
 * school events, which parents see in the app. Holidays and closures stop registers.
 *
 * @property-read AcademicYear|null $year
 * @property-read Collection<int, Term> $terms
 * @property-read Collection<int, CalendarEvent> $events
 */
#[Title('School calendar')]
class Index extends Component
{
    /** @var array{title: string, kind: string, starts_on: string, ends_on: string, starts_at: string, note: string} */
    public array $form = ['title' => '', 'kind' => 'event', 'starts_on' => '', 'ends_on' => '', 'starts_at' => '', 'note' => ''];

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
    }

    #[Computed]
    public function year(): ?AcademicYear
    {
        return AcademicYear::current()->first();
    }

    /**
     * @return Collection<int, Term>
     */
    #[Computed]
    public function terms(): Collection
    {
        return $this->year === null ? new Collection : Term::where('academic_year_id', $this->year->id)->orderBy('starts_on')->get();
    }

    /**
     * @return Collection<int, CalendarEvent>
     */
    #[Computed]
    public function events(): Collection
    {
        if ($this->year === null) {
            return new Collection;
        }

        return CalendarEvent::whereDate('ends_on', '>=', $this->year->starts_on)->whereDate('starts_on', '<=', $this->year->ends_on)
            ->orderBy('starts_on')->orderBy('starts_at')->get();
    }

    /**
     * @return list<CalendarEventKind>
     */
    public function kinds(): array
    {
        return CalendarEventKind::cases();
    }

    public function startCreate(): void
    {
        $this->reset('form', 'editingId');
        $this->resetErrorBag();
        Flux::modal('calendar-event')->show();
    }

    public function startEdit(int $id): void
    {
        $event = CalendarEvent::findOrFail($id);
        $this->editingId = $event->id;
        $this->form = [
            'title' => $event->title, 'kind' => $event->kind->value, 'starts_on' => $event->starts_on->toDateString(),
            'ends_on' => $event->ends_on->toDateString(), 'starts_at' => substr((string) $event->starts_at, 0, 5), 'note' => (string) $event->note,
        ];
        $this->resetErrorBag();
        Flux::modal('calendar-event')->show();
    }

    public function save(SaveCalendarEvent $save): void
    {
        $this->resetErrorBag();
        try {
            $save->handle($this->user(), $this->form, $this->editingId === null ? null : CalendarEvent::findOrFail($this->editingId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        unset($this->events);
        Flux::modal('calendar-event')->close();
        Flux::toast(variant: 'success', text: $this->editingId === null ? __('Added to the calendar.') : __('Saved.'));
    }

    public function delete(int $id, SaveCalendarEvent $save): void
    {
        $save->delete($this->user(), CalendarEvent::findOrFail($id));
        unset($this->events);
        Flux::toast(text: __('Removed from the calendar.'));
    }

    public function addPublicHolidays(SaveCalendarEvent $save): void
    {
        if ($this->year === null) {
            return;
        }
        $added = $save->addPublicHolidays($this->user(), $this->year);
        unset($this->events);
        Flux::toast(variant: 'success', text: $added === 0
            ? __('The public holidays are already on the calendar.')
            : trans_choice(':count public holiday added. Add the Eid holidays when they are announced.|:count public holidays added. Add the Eid holidays when they are announced.', $added));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.calendar.index');
    }
}
