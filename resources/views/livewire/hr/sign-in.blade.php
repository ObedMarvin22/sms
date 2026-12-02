<section class="flex flex-wrap items-center gap-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700/80 dark:bg-zinc-900" data-test="sign-in">
    <span @class(['grid size-10 shrink-0 place-items-center rounded-full', 'bg-green-50 text-green-700 dark:bg-green-950/40 dark:text-green-400' => $row, 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' => ! $row])>
        <flux:icon :name="$row ? 'check' : 'finger-print'" variant="mini" />
    </span>
    <div class="min-w-0 flex-1">
        @if ($row === null)
            <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ __('Good :part. Sign in when you arrive.', ['part' => now()->hour < 12 ? __('morning') : __('afternoon')]) }}</p>
            <p class="text-sm text-zinc-500">{{ today()->format('l j F') }}</p>
        @else
            <p class="font-medium text-zinc-900 dark:text-zinc-100">
                {{ __('Signed in at :time', ['time' => $row->signed_in_at->format('H:i')]) }}@if ($row->late)<flux:badge size="sm" color="amber" class="ms-2">{{ __('late') }}</flux:badge>@endif
            </p>
            <p class="text-sm text-zinc-500">{{ $row->signed_out_at ? __('Signed out at :time', ['time' => $row->signed_out_at->format('H:i')]) : today()->format('l j F') }}</p>
        @endif
    </div>
    @if ($row === null)
        <flux:button variant="primary" icon="finger-print" wire:click="signIn">{{ __('I\'m here') }}</flux:button>
    @elseif ($row->signed_out_at === null)
        <flux:button variant="ghost" icon="arrow-right-start-on-rectangle" wire:click="signOut" wire:confirm="{{ __('Sign out for today?') }}">{{ __('Sign out') }}</flux:button>
    @endif
</section>
