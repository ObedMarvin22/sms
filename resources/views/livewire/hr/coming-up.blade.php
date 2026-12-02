<div>
    @if ($items !== [])
        <flux:callout icon="calendar" variant="warning" data-test="hr-coming-up">
            <flux:callout.heading>{{ trans_choice(':count staff date needs attention|:count staff dates need attention', count($items)) }}</flux:callout.heading>
            <flux:callout.text>
                {{ collect($items)->take(3)->map(fn ($i) => $i['staff']->full_name.': '.mb_strtolower($i['what']).' '.$i['on']->format('j M'))->join('; ') }}@if (count($items) > 3); {{ __('and :n more', ['n' => count($items) - 3]) }}@endif.
            </flux:callout.text>
            <x-slot name="actions"><flux:button size="sm" :href="route('hr.overview')" wire:navigate>{{ __('See them') }}</flux:button></x-slot>
        </flux:callout>
    @endif
</div>
