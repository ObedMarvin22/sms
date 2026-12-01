<?php

namespace App\Livewire\Meetings;

use App\Actions\Meetings\MeetingRules;
use App\Actions\Meetings\RunMeetingDay;
use App\Actions\Timetable\TimetableAccess;
use App\Models\PtaBooking;
use App\Models\PtaMeeting;
use App\Models\Staff;
use App\Models\Student;
use App\Models\User;
use App\Support\Meetings\MeetingDay;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A PTA meeting on the day (Sprint 12, step 4): a teacher's list of families, slot by slot, to
 * tick who came and add walk-ins; and, for staff who manage settings, every teacher at a glance.
 *
 * @property-read Staff|null $teacher
 */
#[Title('PTA meeting on the day')]
class Day extends Component
{
    #[Locked]
    public int $meetingId;

    /** '' shows every teacher (staff who manage settings only). */
    #[Url(as: 'teacher')]
    public string $teacherId = '';

    public ?string $walkInAt = null;

    public string $walkInStudent = '';

    public string $walkInName = '';

    public string $walkInTopic = '';

    public function mount(int $meeting): void
    {
        $found = PtaMeeting::findOrFail($meeting);
        $this->meetingId = $found->id;
        $me = TimetableAccess::staffFor($this->user());
        $teachers = MeetingRules::teachers($found);
        if (! $this->canManage()) {
            abort_unless($me !== null && $teachers->has($me->id), 403);
            $this->teacherId = (string) $me->id;
        } elseif ($this->teacherId !== '' && ! $teachers->has((int) $this->teacherId)) {
            $this->teacherId = '';
        }
    }

    public function canManage(): bool
    {
        return TimetableAccess::canManage($this->user());
    }

    public function meeting(): PtaMeeting
    {
        return PtaMeeting::findOrFail($this->meetingId);
    }

    #[Computed]
    public function teacher(): ?Staff
    {
        return $this->teacherId === '' ? null : (MeetingRules::teachers($this->meeting())->get((int) $this->teacherId)['staff'] ?? null);
    }

    /**
     * @return list<array{start: string, end: string, state: 'booked'|'blocked'|'free', booking: PtaBooking|null}>
     */
    public function rows(): array
    {
        return $this->teacher === null ? [] : MeetingDay::rows($this->meeting(), $this->teacher);
    }

    /**
     * @return list<array{staff: Staff, roles: non-empty-list<string>, location: string|null, booked: int, walk_ins: int, came: int}>
     */
    public function summary(): array
    {
        return MeetingDay::summary($this->meeting());
    }

    /**
     * @return Collection<int, Student>
     */
    public function pupils(): Collection
    {
        return $this->teacher === null || $this->walkInAt === null ? collect() : MeetingRules::pupilsOf($this->meeting(), $this->teacher);
    }

    public function isToday(): bool
    {
        return $this->meeting()->meets_on->isToday();
    }

    public function updatedTeacherId(): void
    {
        unset($this->teacher);
        $this->walkInAt = null;
    }

    public function show(int $staffId): void
    {
        $this->teacherId = (string) $staffId;
        $this->updatedTeacherId();
    }

    public function startWalkIn(string $start): void
    {
        $this->resetErrorBag();
        $this->walkInAt = $start;
        $this->walkInStudent = '';
        $this->walkInName = '';
        $this->walkInTopic = '';
    }

    public function addWalkIn(RunMeetingDay $day): void
    {
        if ($this->teacher === null || $this->walkInAt === null) {
            return;
        }
        $this->attempt(fn () => $day->addWalkIn($this->user(), $this->meeting(), $this->teacher, (int) $this->walkInStudent, $this->walkInName, $this->walkInAt, $this->walkInTopic),
            __('Added to :at.', ['at' => $this->walkInAt]));
        if ($this->getErrorBag()->isEmpty()) {
            $this->walkInAt = null;
        }
    }

    public function toggleCame(int $bookingId, RunMeetingDay $day): void
    {
        $booking = $this->booking($bookingId);
        $this->attempt(fn () => $day->markAttended($this->user(), $booking, $booking->attended_at === null));
    }

    public function cancelBooking(int $bookingId, RunMeetingDay $day): void
    {
        $booking = $this->booking($bookingId);
        $this->attempt(fn () => $day->cancel($this->user(), $booking), __(':time is free again.', ['time' => substr($booking->starts_at, 0, 5)]));
    }

    private function booking(int $id): PtaBooking
    {
        return PtaBooking::where(['pta_meeting_id' => $this->meetingId, 'staff_id' => (int) $this->teacherId])->findOrFail($id);
    }

    private function attempt(callable $action, ?string $done = null): void
    {
        $this->resetErrorBag();
        try {
            $action();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        if ($done !== null) {
            Flux::toast(variant: 'success', text: $done);
        }
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.meetings.day');
    }
}
