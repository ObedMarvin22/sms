<?php

namespace App\Livewire\Chat;

use App\Actions\Chat\SaveChatSettings;
use App\Enums\PermissionKey;
use App\Support\Chat\ChatSettings;
use App\Support\Tenancy\CurrentSchool;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * School setup → Messages: what parents are told about reply times, teachers' default quiet
 * hours, and the urgent-message SMS delay.
 */
#[Title('Message settings')]
class Settings extends Component
{
    /** @var array{response_expectation: string, quiet: array{start: string, end: string, weekends: bool}, urgent_minutes: int|string} */
    public array $form = ['response_expectation' => '', 'quiet' => ['start' => '18:00', 'end' => '07:00', 'weekends' => true], 'urgent_minutes' => 30];

    public function mount(CurrentSchool $currentSchool): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);

        $settings = ChatSettings::for($currentSchool->require());
        $this->form = [
            'response_expectation' => $settings->responseExpectation(),
            'quiet' => $settings->quietHours()->toArray(),
            'urgent_minutes' => $settings->urgentSmsMinutes(),
        ];
    }

    public function save(CurrentSchool $currentSchool, SaveChatSettings $save): void
    {
        $this->authorize(PermissionKey::SettingsManage->value);
        $this->resetErrorBag();

        try {
            $save->handle($currentSchool->require(), $this->form);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        Flux::toast(variant: 'success', text: __('Message settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.chat.settings');
    }
}
