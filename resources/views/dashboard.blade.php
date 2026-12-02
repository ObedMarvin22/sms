<x-layouts::app :title="__('Dashboard')">
    <div class="flex max-w-6xl flex-col gap-6">
        <flux:heading size="xl">{{ $currentSchool->name }}</flux:heading>

        <flux:text>{{ __('Welcome, :name.', ['name' => auth()->user()->name]) }}</flux:text>

        @can(\App\Enums\PermissionKey::SettingsManage->value)
            @unless (app(\App\Support\Setup\SetupProgress::class)->isComplete())
                <flux:callout icon="clipboard-document-check" data-test="setup-banner">
                    <flux:callout.heading>{{ __('Finish setting up your school') }}</flux:callout.heading>
                    <flux:callout.text>{{ __('A few steps remain before you can add students.') }}</flux:callout.text>
                    <x-slot name="actions">
                        <flux:button size="sm" variant="primary" :href="route('setup')" wire:navigate>{{ __('Continue setup') }}</flux:button>
                    </x-slot>
                </flux:callout>
            @endunless
        @endcan

        @php($roles = auth()->user()->getRoleNames()->map(fn ($name) => \App\Enums\RoleKey::tryFrom($name)?->label() ?? $name))
        <div class="flex flex-wrap gap-2" data-test="dashboard-roles">
            @forelse ($roles as $role)
                <flux:badge color="zinc">{{ $role }}</flux:badge>
            @empty
                <flux:text>{{ __('You have no role at this school yet. Ask an administrator.') }}</flux:text>
            @endforelse
        </div>

        @if (\App\Actions\Timetable\TimetableAccess::staffFor(auth()->user()))
            {{-- Staff sign in when they arrive (Sprint 14). --}}
            <livewire:hr.sign-in />
            <livewire:timetable.now-next />
        @endif

        {{-- A class teacher's own class (Sprint 13). --}}
        @if (\App\Livewire\Analytics\MyClass::streamsFor(auth()->user())->isNotEmpty())
            <livewire:analytics.my-class />
        @endif

        {{-- Staff dates coming up, for HR staff (Sprint 14). --}}
        @can(\App\Enums\PermissionKey::HrManage->value)
            <livewire:hr.coming-up />
        @endcan

        {{-- Heads and proprietors: the whole school (Sprint 13). The bursar keeps the finance summary. --}}
        @can(\App\Enums\PermissionKey::AnalyticsView->value)
            <livewire:analytics.overview />
        @elsecan(\App\Enums\PermissionKey::FinanceView->value)
            <livewire:reports.finance-summary />
        @endcan
    </div>
</x-layouts::app>
