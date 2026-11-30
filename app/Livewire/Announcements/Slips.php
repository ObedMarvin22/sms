<?php

namespace App\Livewire\Announcements;

use App\Actions\Announcements\AnnouncementRules;
use App\Actions\Announcements\PermissionSlips;
use App\Enums\PermissionKey;
use App\Models\Enrolment;
use App\Models\PermissionSlip;
use App\Models\Stream;
use App\Models\User;
use Flux\Flux;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Parents → Permission slips: send a slip to your classes (heads: any class), with an answer-by
 * date and an optional cost, and see the answers per class.
 *
 * @property-read Collection<int, Stream> $streams
 * @property-read Collection<int, PermissionSlip> $slips
 */
#[Title('Permission slips')]
class Slips extends Component
{
    /** @var array{title: string, details: string, stream_ids: list<string>, answer_by: string, cost: string} */
    public array $form = ['title' => '', 'details' => '', 'stream_ids' => [], 'answer_by' => '', 'cost' => ''];

    public ?int $openId = null;

    public function mount(): void
    {
        $this->authorize(PermissionKey::AnnouncementsSend->value);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return Collection<int, Stream>
     */
    #[Computed]
    public function streams(): Collection
    {
        return AnnouncementRules::streamsFor($this->user());
    }

    /**
     * @return Collection<int, PermissionSlip>
     */
    #[Computed]
    public function slips(): Collection
    {
        $mine = $this->streams->modelKeys();

        return PermissionSlip::with(['creator', 'answers.student'])->latest('id')->limit(50)->get()
            ->filter(fn (PermissionSlip $slip) => array_intersect($slip->stream_ids, $mine) !== [])->values();
    }

    /**
     * Children the slip is for and their answers: [total, agreed, declined].
     *
     * @return array{int, int, int}
     */
    public function tally(PermissionSlip $slip): array
    {
        $total = Enrolment::current()->whereIn('stream_id', $slip->stream_ids)->count();

        return [$total, $slip->answers->where('agreed', true)->count(), $slip->answers->where('agreed', false)->count()];
    }

    public function startCreate(): void
    {
        $this->reset('form');
        if ($this->streams->count() === 1) {
            $this->form['stream_ids'] = [(string) $this->streams->sole()->id];
        }
        $this->resetErrorBag();
        Flux::modal('slip')->show();
    }

    public function send(PermissionSlips $slips): void
    {
        $this->resetErrorBag();
        try {
            $slips->send($this->user(), $this->form);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        unset($this->slips);
        Flux::modal('slip')->close();
        Flux::toast(variant: 'success', text: __('Sent. Parents can answer in the app.'));
    }

    public function withdraw(int $id, PermissionSlips $slips): void
    {
        try {
            $slips->withdraw($this->user(), PermissionSlip::findOrFail($id));
        } catch (AuthorizationException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }
        unset($this->slips);
    }

    public function render(): View
    {
        return view('livewire.announcements.slips');
    }
}
