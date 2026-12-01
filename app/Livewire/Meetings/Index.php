<?php

namespace App\Livewire\Meetings;

use App\Actions\Meetings\MeetingRules;
use App\Actions\Meetings\SaveMeeting;
use App\Enums\PermissionKey;
use App\Models\PtaMeeting;
use App\Models\SchoolClass;
use App\Models\User;
use App\Support\Meetings\MeetingSlots;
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
 * Parents → PTA meetings (Sprint 12, step 1): meeting days when parents book a slot with each of
 * their children's teachers.
 *
 * @property-read Collection<int, PtaMeeting> $meetings
 * @property-read Collection<int, SchoolClass> $classes
 */
#[Title('PTA meetings')]
class Index extends Component
{
    /** @var array<string, mixed> */
    public array $form = [];

    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
    }

    /**
     * @return Collection<int, PtaMeeting>
     */
    #[Computed]
    public function meetings(): Collection
    {
        return PtaMeeting::orderByDesc('meets_on')->get();
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    #[Computed]
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get();
    }

    /**
     * @return array{slots: int, teachers: int}
     */
    public function sizes(PtaMeeting $meeting): array
    {
        return ['slots' => count(MeetingSlots::for($meeting)), 'teachers' => MeetingRules::teachers($meeting)->count()];
    }

    public function startCreate(): void
    {
        $day = today()->addWeeks(2)->next('Friday');
        $this->editingId = null;
        $this->form = [
            'title' => 'End of term PTA meeting', 'meets_on' => $day->toDateString(), 'starts_at' => '14:00', 'ends_at' => '17:00',
            'slot_minutes' => '10', 'break_starts_at' => '', 'break_ends_at' => '',
            'booking_opens_at' => now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i'), 'booking_closes_at' => $day->subDay()->setTime(18, 0)->format('Y-m-d\TH:i'),
            'teachers' => PtaMeeting::ALL_TEACHERS, 'school_class_ids' => [], 'note' => '',
        ];
        $this->resetErrorBag();
        Flux::modal('meeting')->show();
    }

    public function startEdit(int $id): void
    {
        $m = PtaMeeting::findOrFail($id);
        $this->editingId = $m->id;
        $this->form = [
            'title' => $m->title, 'meets_on' => $m->meets_on->toDateString(), 'starts_at' => substr($m->starts_at, 0, 5), 'ends_at' => substr($m->ends_at, 0, 5),
            'slot_minutes' => (string) $m->slot_minutes, 'break_starts_at' => substr((string) $m->break_starts_at, 0, 5), 'break_ends_at' => substr((string) $m->break_ends_at, 0, 5),
            'booking_opens_at' => $m->booking_opens_at->format('Y-m-d\TH:i'), 'booking_closes_at' => $m->booking_closes_at->format('Y-m-d\TH:i'),
            'teachers' => $m->teachers, 'school_class_ids' => array_map(strval(...), $m->school_class_ids ?? []), 'note' => (string) $m->note,
        ];
        $this->resetErrorBag();
        Flux::modal('meeting')->show();
    }

    public function save(SaveMeeting $save): void
    {
        $this->resetErrorBag();
        try {
            $save->handle($this->user(), $this->form, $this->editingId === null ? null : PtaMeeting::findOrFail($this->editingId));
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        unset($this->meetings);
        Flux::modal('meeting')->close();
        Flux::toast(variant: 'success', text: __('Saved, and on the school calendar.'));
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.meetings.index');
    }
}
