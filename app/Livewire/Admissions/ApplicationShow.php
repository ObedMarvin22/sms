<?php

namespace App\Livewire\Admissions;

use App\Actions\Admissions\ApplicationFee;
use App\Actions\Admissions\ChangeApplicationStatus;
use App\Enums\ApplicationStatus;
use App\Enums\PaymentMethod;
use App\Enums\PermissionKey;
use App\Models\AdmissionApplication;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Activitylog\Models\Activity;

/**
 * One application (step 4): the child, the parent, the documents, the fee, the history, and
 * the decisions (invite, offer, waiting list, decline). Staff who record payments can mark the
 * fee paid at the office; deciding needs admissions.manage.
 */
#[Title('Application')]
class ApplicationShow extends Component
{
    #[Locked]
    public int $applicationId;

    #[Locked]
    public string $move = '';

    public string $interviewAt = '';

    public string $note = '';

    public string $feeMethod = 'cash';

    public string $feeReference = '';

    public function mount(AdmissionApplication $application): void
    {
        $this->authorize('view-applications');
        $this->applicationId = $application->id;
    }

    public function application(): AdmissionApplication
    {
        return AdmissionApplication::with(['intake.schoolClass', 'programme', 'documents'])->findOrFail($this->applicationId);
    }

    public function canDecide(): bool
    {
        return $this->user()->can(PermissionKey::AdmissionsManage->value);
    }

    public function canRecordFee(): bool
    {
        return $this->user()->can(PermissionKey::PaymentsRecord->value);
    }

    /**
     * @return list<ApplicationStatus>
     */
    public function moves(): array
    {
        return ChangeApplicationStatus::MOVES[$this->application()->status->value] ?? [];
    }

    /**
     * @return Collection<int, Activity>
     */
    public function history(): Collection
    {
        return Activity::with('causer')->where('log_name', 'admissions')->where('subject_type', (new AdmissionApplication)->getMorphClass())
            ->where('subject_id', $this->applicationId)->latest('id')->limit(20)->get()->toBase();
    }

    public function startMove(string $status): void
    {
        $to = ApplicationStatus::from($status);
        abort_unless(in_array($to, $this->moves(), true), 403);
        $this->move = $to->value;
        $this->note = '';
        $this->interviewAt = $to === ApplicationStatus::Invited ? now()->next('Saturday')->setTime(9, 0)->format('Y-m-d\TH:i') : '';
        $this->resetErrorBag();
        Flux::modal('move')->show();
    }

    public function confirmMove(ChangeApplicationStatus $change): void
    {
        $this->resetErrorBag();
        try {
            $change->handle($this->user(), $this->application(), ApplicationStatus::from($this->move), ['interview_at' => $this->interviewAt, 'note' => $this->note]);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('move')->close();
        Flux::toast(variant: 'success', text: __('Done. The parent sees it on their application page.'));
    }

    public function recordFee(ApplicationFee $fee): void
    {
        $this->resetErrorBag();
        try {
            $fee->recordAtOffice($this->user(), $this->application(), $this->feeMethod, $this->feeReference);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        Flux::modal('fee')->close();
        Flux::toast(variant: 'success', text: __('The application fee is marked paid.'));
    }

    /**
     * @return list<PaymentMethod>
     */
    public function officeMethods(): array
    {
        return [PaymentMethod::Cash, PaymentMethod::MobileMoney, PaymentMethod::Bank];
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.admissions.application-show', ['application' => $this->application()]);
    }
}
