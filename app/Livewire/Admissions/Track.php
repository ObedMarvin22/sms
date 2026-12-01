<?php

namespace App\Livewire\Admissions;

use App\Models\AdmissionApplication;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * A parent's private page for one application (online admissions): where it stands and what
 * happens next. Found by reference and the tracking key from the link; the key is checked in
 * constant time, and a wrong one looks the same as no application at all.
 */
#[Layout('layouts::public')]
#[Title('Your application')]
class Track extends Component
{
    #[Locked]
    public string $reference = '';

    #[Url]
    #[Locked]
    public string $key = '';

    #[Locked]
    public int $applicationId = 0;

    public function mount(string $reference): void
    {
        $application = AdmissionApplication::where('reference', $reference)->first();
        abort_if($application === null || ! $application->hasTrackingKey($this->key), 404);
        $this->reference = $reference;
        $this->applicationId = $application->id;
    }

    public function application(): AdmissionApplication
    {
        return AdmissionApplication::with(['intake.schoolClass', 'programme', 'documents'])->findOrFail($this->applicationId);
    }

    public function render(): View
    {
        return view('livewire.admissions.track', ['application' => $this->application()]);
    }
}
