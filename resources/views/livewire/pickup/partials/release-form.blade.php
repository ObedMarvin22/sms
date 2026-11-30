{{-- One option's release form on the handover screen: the PIN or code (if any), the face check. --}}
<form wire:submit="release('{{ $kind }}', {{ $id }})" class="mt-3 flex flex-wrap items-end gap-3">
    @if ($codeLabel)
        <div class="w-36">
            <flux:input wire:model="codes.{{ $key }}" :label="$codeLabel" inputmode="numeric" maxlength="6" autocomplete="off" data-test="code" />
        </div>
    @endif
    <flux:checkbox wire:model="faces.{{ $key }}" :label="$faceLabel" class="pb-2" data-test="face" />
    <flux:button type="submit" variant="primary" icon="check" data-test="release">{{ __('Release') }}</flux:button>
    <div class="basis-full">
        <flux:error name="{{ $key }}.code" />
        <flux:error name="{{ $key }}.face_checked" />
        <flux:error name="{{ $key }}.id" />
    </div>
</form>
