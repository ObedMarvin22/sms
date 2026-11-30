<div class="flex max-w-2xl flex-col gap-6">
    <div>
        <flux:heading size="xl">{{ __('Messages') }}</flux:heading>
        <flux:text>{{ __('How parent–teacher messages work at your school. Messages are kept by the school and can never be deleted.') }}</flux:text>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:fieldset>
            <flux:legend>{{ __('Reply time shown to parents') }}</flux:legend>
            <flux:input wire:model="form.response_expectation" maxlength="200" data-test="response-expectation"
                        :description="__('Shown above every conversation in the parent app. Leave empty to show nothing.')" />
            <flux:error name="response_expectation" />
        </flux:fieldset>

        <flux:fieldset>
            <flux:legend>{{ __('Teachers\' quiet hours') }}</flux:legend>
            <flux:text class="mb-3">{{ __('Parents can still write, but teachers get no notification or email in these hours. Each teacher can set their own under Messages.') }}</flux:text>
            <div class="grid grid-cols-2 gap-3 sm:max-w-sm">
                <flux:input type="time" wire:model="form.quiet.start" :label="__('From')" />
                <flux:input type="time" wire:model="form.quiet.end" :label="__('Until')" />
            </div>
            <flux:checkbox wire:model="form.quiet.weekends" :label="__('Quiet all weekend')" class="mt-3" />
            <flux:error name="quiet" />
        </flux:fieldset>

        <flux:fieldset>
            <flux:legend>{{ __('Urgent messages') }}</flux:legend>
            <div class="sm:max-w-xs">
                <flux:input type="number" min="5" max="1440" wire:model="form.urgent_minutes" :label="__('Text the parent after (minutes)')" />
            </div>
            <flux:text class="mt-2">{{ __('When a teacher marks a message urgent and the parent has not read it in this time, the parent gets one SMS asking them to open the app. It uses your SMS credit and never includes the message itself.') }}</flux:text>
            <flux:error name="urgent_minutes" />
        </flux:fieldset>

        <div>
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</div>
