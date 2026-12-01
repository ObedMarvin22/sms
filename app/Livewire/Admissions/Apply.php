<?php

namespace App\Livewire\Admissions;

use App\Actions\Admissions\ApplicationCode;
use App\Actions\Admissions\SubmitApplication;
use App\Enums\Gender;
use App\Enums\GuardianRelationship;
use App\Enums\SchoolLevel;
use App\Models\AdmissionIntake;
use App\Models\Programme;
use App\Notifications\ApplicationReceived;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The public Apply page on the school's address (online admissions, step 2). No account: the
 * parent confirms their phone with an SMS code, fills in the child and their own details,
 * attaches the documents the school asks for, and gets a reference and a tracking link.
 *
 * @property-read Collection<int, AdmissionIntake> $intakes
 * @property-read AdmissionIntake|null $intake
 * @property-read Collection<int, Programme> $programmes
 */
#[Layout('layouts::public')]
#[Title('Apply')]
class Apply extends Component
{
    use WithFileUploads;

    /** @var array<string, string> */
    public array $form = [
        'admission_intake_id' => '', 'first_name' => '', 'last_name' => '', 'other_names' => '', 'date_of_birth' => '', 'gender' => '',
        'previous_school' => '', 'programme_id' => '', 'guardian_name' => '', 'relationship' => '', 'phone' => '', 'email' => '',
        'address' => '', 'website' => '',
    ];

    public string $code = '';

    /** @var array<int, TemporaryUploadedFile|null> document number => file */
    public array $files = [];

    #[Locked]
    public bool $codeSent = false;

    #[Locked]
    public ?string $confirmedPhone = null;

    /** @var array{reference: string, url: string, fee: string|null}|null */
    #[Locked]
    public ?array $done = null;

    public function mount(): void
    {
        if ($this->intakes->count() === 1) {
            $this->form['admission_intake_id'] = (string) $this->intakes->first()?->id;
        }
    }

    /**
     * @return Collection<int, AdmissionIntake>
     */
    #[Computed]
    public function intakes(): Collection
    {
        return AdmissionIntake::with('schoolClass')->openOn(CarbonImmutable::today())->get()
            ->sortBy(fn (AdmissionIntake $i) => [$i->entry_year, $i->schoolClass->sequence])->values();
    }

    #[Computed]
    public function intake(): ?AdmissionIntake
    {
        return $this->intakes->firstWhere('id', (int) $this->form['admission_intake_id']);
    }

    /**
     * @return Collection<int, Programme>
     */
    #[Computed]
    public function programmes(): Collection
    {
        return $this->intake?->schoolClass->level === SchoolLevel::Shs ? Programme::orderBy('name')->get() : new Collection;
    }

    /**
     * @return list<GuardianRelationship>
     */
    public function relationships(): array
    {
        return GuardianRelationship::cases();
    }

    /**
     * @return list<Gender>
     */
    public function genders(): array
    {
        return Gender::cases();
    }

    public function updatedFormAdmissionIntakeId(): void
    {
        unset($this->intake, $this->programmes);
        $this->files = [];
    }

    public function updatedFormPhone(): void
    {
        // A different number needs its own code.
        $this->codeSent = false;
        $this->confirmedPhone = null;
    }

    public function sendCode(ApplicationCode $codes): void
    {
        $this->resetErrorBag(['phone', 'code']);
        try {
            $codes->send($this->form['phone'], (string) request()->ip());
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->codeSent = true;
    }

    public function confirmCode(ApplicationCode $codes): void
    {
        $this->resetErrorBag(['phone', 'code']);
        try {
            $codes->confirm($this->form['phone'], $this->code);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }
        $this->confirmedPhone = $this->form['phone'];
        $this->code = '';
    }

    public function submit(SubmitApplication $submit, CurrentSchool $currentSchool): void
    {
        $this->resetErrorBag();
        try {
            $result = $submit->handle($this->form, $this->files, (string) request()->ip());
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        $application = $result['application'];
        $url = route('admissions.track', ['reference' => $application->reference, 'key' => $result['key']]);
        if ($application->email !== null) {
            Notification::route('mail', $application->email)->notify(new ApplicationReceived(
                $currentSchool->require()->name, $application->child_name, $application->reference, $url,
            ));
        }
        $this->done = ['reference' => $application->reference, 'url' => $url, 'fee' => $application->fee->isZero() ? null : $application->fee->format()];
    }

    public function render(): View
    {
        return view('livewire.admissions.apply');
    }
}
