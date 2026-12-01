<?php

namespace App\Livewire\Meetings;

use App\Actions\Meetings\MeetingRules;
use App\Actions\Meetings\SetMeetingTimes;
use App\Actions\Timetable\TimetableAccess;
use App\Models\PtaMeeting;
use App\Models\PtaMeetingTeacher;
use App\Models\Staff;
use App\Models\User;
use App\Support\Meetings\MeetingSlots;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * My PTA meetings (Sprint 12, step 2): for each coming meeting, where parents find me and which
 * slots I am not available. Staff who manage settings can choose any of the meeting's teachers.
 *
 * @property-read Collection<int, PtaMeeting> $meetings
 * @property-read PtaMeeting|null $meeting
 * @property-read Staff|null $teacher
 */
#[Title('My PTA meetings')]
class MyTimes extends Component
{
    #[Url(as: 'meeting')]
    public string $meetingId = '';

    #[Url(as: 'teacher')]
    public string $teacherId = '';

    public string $location = '';

    /** @var list<string> slot starts I am not available */
    public array $blocked = [];

    public function mount(): void
    {
        abort_unless(Auth::user() instanceof User && $this->user()->can('view-timetable'), 403);
        if ($this->meeting === null) {
            $this->meetingId = (string) ($this->meetings->first()->id ?? '');
        }
        $this->load();
    }

    public function canManage(): bool
    {
        return TimetableAccess::canManage($this->user());
    }

    /**
     * Coming meetings this person meets parents at (all of them, for staff who manage settings).
     *
     * @return Collection<int, PtaMeeting>
     */
    #[Computed]
    public function meetings(): Collection
    {
        $me = TimetableAccess::staffFor($this->user());

        return PtaMeeting::whereDate('meets_on', '>=', today())->orderBy('meets_on')->get()->toBase()
            ->filter(fn (PtaMeeting $m) => $this->canManage() || ($me !== null && MeetingRules::teachers($m)->has($me->id)))->values();
    }

    #[Computed]
    public function meeting(): ?PtaMeeting
    {
        return $this->meetings->firstWhere('id', (int) $this->meetingId);
    }

    /**
     * @return Collection<int, array{staff: Staff, roles: non-empty-list<string>}>
     */
    public function teachers(): Collection
    {
        return $this->meeting === null ? collect() : MeetingRules::teachers($this->meeting);
    }

    #[Computed]
    public function teacher(): ?Staff
    {
        if ($this->canManage() && $this->teacherId !== '') {
            return $this->teachers()->get((int) $this->teacherId)['staff'] ?? null;
        }
        $me = TimetableAccess::staffFor($this->user());

        return $me !== null && $this->teachers()->has($me->id) ? $me : ($this->canManage() ? $this->teachers()->first()['staff'] ?? null : null);
    }

    /**
     * @return list<array{start: string, end: string, booked: bool}>
     */
    public function slots(): array
    {
        if ($this->meeting === null || $this->teacher === null) {
            return [];
        }
        $booked = MeetingRules::bookedStarts($this->meeting, $this->teacher);

        return array_map(fn (array $s) => [...$s, 'booked' => in_array($s['start'], $booked, true)], MeetingSlots::for($this->meeting));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['meetingId', 'teacherId'], true)) {
            unset($this->meeting, $this->teacher);
            $this->load();
        }
    }

    public function toggle(string $start): void
    {
        $this->blocked = in_array($start, $this->blocked, true)
            ? array_values(array_diff($this->blocked, [$start]))
            : [...$this->blocked, $start];
    }

    public function save(SetMeetingTimes $set): void
    {
        if ($this->meeting === null || $this->teacher === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            $set->handle($this->user(), $this->meeting, $this->teacher, $this->location, $this->blocked);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::toast(variant: 'success', text: __('Saved. Parents can book the times you left free.'));
    }

    private function load(): void
    {
        $row = $this->meeting === null || $this->teacher === null ? null
            : PtaMeetingTeacher::where(['pta_meeting_id' => $this->meeting->id, 'staff_id' => $this->teacher->id])->first();
        $this->location = (string) $row?->location;
        $this->blocked = $row->blocked ?? [];
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.meetings.my-times');
    }
}
