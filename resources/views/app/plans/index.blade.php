@extends('layouts.app')
@section('title', 'My plans')
@section('content')
    @forelse ($subscriptions as $subscription)
        <div class="card mb-5" x-data="{ open: {{ $subscription->status === 'active' && $loop->first ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2"><span class="badge badge-blue">{{ $subscription->period }}</span><x-status :value="$subscription->status" />@if ($subscription->auto_renew) <span class="badge badge-gray">auto-renew</span> @endif</div>
                    <h2 class="mt-2 text-lg font-semibold">{{ $subscription->routePlan->title }}</h2>
                    <p class="text-sm text-slate-600">{{ $subscription->fromStop->pickupPoint->name }} → {{ $subscription->toStop->pickupPoint->name }} · {{ $subscription->starts_on->format('j M') }} – {{ $subscription->ends_on->format('j M Y') }}</p>
                </div>
                <div class="text-right">
                    <p class="text-2xl font-semibold text-slate-900">@taka($subscription->price)</p>
                    <p class="text-xs text-slate-500">@taka($subscription->per_trip_value) per trip · {{ $subscription->skips_used }} of {{ config('rideme.subscription.max_skips.'.$subscription->period) }} skips used</p>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline btn-sm" @click="open = !open" x-text="open ? 'Hide days' : 'Show days ({{ $subscription->bookings->count() }})'"></button>
                @if ($subscription->status === 'active')
                    <form method="POST" action="{{ route('app.plans.cancel', $subscription) }}" onsubmit="return confirm('Cancel this plan? Unused days are refunded less {{ config('rideme.subscription.cancel_fee_percent') }}%.')">@csrf <button class="btn btn-ghost btn-sm text-red-600">Cancel plan</button></form>
                @endif
            </div>
            <div x-show="open" x-cloak x-transition class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($subscription->bookings as $booking)
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <span><span class="font-medium text-slate-900">{{ $booking->trip->departure_at->format('D j M') }}</span> <x-status :value="$booking->status" /></span>
                        @if ($subscription->status === 'active' && $booking->status === 'confirmed' && $booking->trip->departure_at->isFuture())
                            <form method="POST" action="{{ route('app.plans.skip', [$subscription, $booking]) }}">@csrf <button class="text-xs font-semibold text-brand-700 hover:underline">Skip</button></form>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="card text-center">
            <p class="font-semibold text-slate-900">You have no plans yet</p>
            <p class="mt-1 text-sm text-slate-600">Open a route that offers a weekly, monthly or yearly plan and subscribe from its page.</p>
            <a href="{{ route('app.rides.search') }}" class="btn btn-primary btn-sm mt-4">Find a route</a>
        </div>
    @endforelse
@endsection
