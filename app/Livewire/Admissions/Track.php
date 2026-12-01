<?php

namespace App\Livewire\Admissions;

use App\Actions\Admissions\ApplicationFee;
use App\Actions\Admissions\RespondToApplication;
use App\Actions\Paystack\SettlePaystackTransaction;
use App\Enums\PaystackTransactionStatus;
use App\Models\AdmissionApplication;
use App\Models\PaystackTransaction;
use App\Services\Paystack\PaystackException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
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

    public function mount(string $reference, SettlePaystackTransaction $settle): void
    {
        $application = AdmissionApplication::where('reference', $reference)->first();
        abort_if($application === null || ! $application->hasTrackingKey($this->key), 404);
        $this->reference = $reference;
        $this->applicationId = $application->id;

        // Back from Paystack (it adds ?trxref=…): check it now rather than wait for the webhook.
        $trxref = (string) request()->query('trxref', '');
        $transaction = $trxref === '' ? null : PaystackTransaction::where(['reference' => $trxref, 'admission_application_id' => $application->id])->first();
        if ($transaction !== null && $transaction->status === PaystackTransactionStatus::Pending) {
            try {
                $settle->handle($transaction);
            } catch (PaystackException) {
                // Paystack unreachable: the webhook or tonight's check will record it.
            }
        }
    }

    public function accept(RespondToApplication $respond): void
    {
        $this->respond(fn () => $respond->accept($this->application()));
    }

    public function decline(RespondToApplication $respond): void
    {
        $this->respond(fn () => $respond->decline($this->application()));
    }

    public function withdraw(RespondToApplication $respond): void
    {
        $this->respond(fn () => $respond->withdraw($this->application()));
    }

    private function respond(callable $answer): void
    {
        try {
            $answer();
        } catch (ValidationException $e) {
            $this->addError('status', (string) collect($e->errors())->flatten()->first());
        }
    }

    /**
     * Starts paying the application fee on Paystack, which sends the parent back here.
     */
    public function pay(ApplicationFee $fee): void
    {
        try {
            $result = $fee->startOnline($this->application(), route('admissions.track', ['reference' => $this->reference, 'key' => $this->key]));
        } catch (ValidationException $e) {
            $this->addError('fee', (string) collect($e->errors())->flatten()->first());

            return;
        }
        $this->redirect($result['authorization_url']);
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
