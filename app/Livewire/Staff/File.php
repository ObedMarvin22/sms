<?php

namespace App\Livewire\Staff;

use App\Actions\Hr\SaveStaffFile;
use App\Actions\Hr\StaffDocuments;
use App\Actions\Hr\StaffFileAccess;
use App\Actions\Timetable\TimetableAccess;
use App\Enums\PayMethod;
use App\Enums\StaffDocumentKind;
use App\Enums\StaffKind;
use App\Models\Staff;
use App\Models\StaffDocument;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * A staff member's file (Sprint 14, step 1): employment, private details and pay, each edited
 * in its own form by staff who manage HR. Staff see their own file read-only ("My staff file").
 */
#[Title('Staff file')]
class File extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $staffId;

    public ?string $editing = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public string $docKind = 'contract';

    public string $docLabel = '';

    public string $docExpires = '';

    /** @var TemporaryUploadedFile|null */
    public $upload = null;

    public function mount(?int $staff = null): void
    {
        $user = $this->user();
        $found = $staff === null ? TimetableAccess::staffFor($user) : Staff::find($staff);
        abort_if($found === null, 404);
        abort_unless(StaffFileAccess::canSeeFile($user, $found), 403);
        $this->staffId = $found->id;
    }

    public function staff(): Staff
    {
        return Staff::with('user')->findOrFail($this->staffId);
    }

    public function canSeePrivate(): bool
    {
        return StaffFileAccess::canSeePrivate($this->user(), $this->staff());
    }

    public function canEdit(): bool
    {
        return StaffFileAccess::canEdit($this->user());
    }

    public function isSelf(): bool
    {
        return StaffFileAccess::isSelf($this->user(), $this->staff());
    }

    public function edit(string $section): void
    {
        abort_unless($this->canEdit() && in_array($section, SaveStaffFile::SECTIONS, true), 403);
        $s = $this->staff();
        $this->resetErrorBag();
        $this->editing = $section;
        $this->form = match ($section) {
            'employment' => [
                'kind' => $s->kind->value, 'job_title' => $s->job_title, 'department' => $s->department, 'grade' => $s->grade,
                'employed_on' => $s->employed_on?->toDateString(), 'probation_ends_on' => $s->probation_ends_on?->toDateString(),
                'contract_ends_on' => $s->contract_ends_on?->toDateString(),
                'qualifications' => array_pad($s->qualifications ?? [], max(2, count($s->qualifications ?? []) + 1), ['name' => '', 'institution' => '', 'year' => '']),
            ],
            'personal' => [
                'date_of_birth' => $s->date_of_birth, 'ghana_card' => $s->ghana_card, 'ssnit_number' => $s->ssnit_number, 'address' => $s->address,
                'next_of_kin_name' => $s->next_of_kin_name, 'next_of_kin_relationship' => $s->next_of_kin_relationship, 'next_of_kin_phone' => $s->next_of_kin_phone,
            ],
            default => [
                'pay_method' => $s->pay_method->value ?? '', 'bank_name' => $s->bank_name, 'bank_branch' => $s->bank_branch,
                'bank_account' => $s->bank_account, 'momo_number' => $s->momo_number,
            ],
        };
        Flux::modal('staff-file')->show();
    }

    public function save(SaveStaffFile $save): void
    {
        if ($this->editing === null) {
            return;
        }
        try {
            $save->handle($this->user(), $this->staff(), $this->editing, $this->form);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->editing = null;
        Flux::modal('staff-file')->close();
        Flux::toast(variant: 'success', text: __('Staff file saved.'));
    }

    /**
     * @return Collection<int, StaffDocument>
     */
    public function documents(): Collection
    {
        return StaffDocument::where('staff_id', $this->staffId)->orderBy('kind')->orderByDesc('created_at')->get();
    }

    public function startDocument(): void
    {
        abort_unless($this->canEdit(), 403);
        $this->resetErrorBag();
        $this->reset('docKind', 'docLabel', 'docExpires', 'upload');
        Flux::modal('staff-document')->show();
    }

    public function addDocument(StaffDocuments $documents): void
    {
        try {
            $documents->add($this->user(), $this->staff(), ['kind' => $this->docKind, 'label' => $this->docLabel, 'expires_on' => $this->docExpires], $this->upload);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->reset('docKind', 'docLabel', 'docExpires', 'upload');
        Flux::modal('staff-document')->close();
        Flux::toast(variant: 'success', text: __('Document added.'));
    }

    public function removeDocument(int $id, StaffDocuments $documents): void
    {
        $documents->remove($this->user(), StaffDocument::where('staff_id', $this->staffId)->findOrFail($id));
        Flux::toast(text: __('Document removed.'));
    }

    /**
     * @return list<StaffDocumentKind>
     */
    public function documentKinds(): array
    {
        return StaffDocumentKind::cases();
    }

    /**
     * @return list<StaffKind>
     */
    public function kinds(): array
    {
        return StaffKind::cases();
    }

    /**
     * @return list<PayMethod>
     */
    public function payMethods(): array
    {
        return PayMethod::cases();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public function render(): View
    {
        return view('livewire.staff.file', ['s' => $this->staff()]);
    }
}
