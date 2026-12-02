@php
    $color = match ($status) {
        \App\Enums\LeaveStatus::Approved => 'green',
        \App\Enums\LeaveStatus::Pending => 'amber',
        \App\Enums\LeaveStatus::Declined => 'red',
        default => 'zinc',
    };
@endphp
<flux:badge size="sm" :color="$color">{{ $status->label() }}</flux:badge>
