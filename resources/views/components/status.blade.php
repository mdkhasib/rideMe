@props(['value'])
@php
    $tone = match ($value) {
        'confirmed', 'approved', 'active', 'completed', 'paid', 'accepted', 'closed', 'boarded' => 'badge-green',
        'pending', 'scheduled', 'requested', 'due', 'open', 'paused', 'in_progress', 'returned' => 'badge-amber',
        'cancelled', 'rejected', 'suspended', 'no_show', 'failed', 'expired' => 'badge-red',
        'refunded' => 'badge-blue',
        default => 'badge-gray',
    };
@endphp
<span class="badge {{ $tone }}">{{ str_replace('_', ' ', $value) }}</span>
