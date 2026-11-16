@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
    @php $next = $upcoming->first(); @endphp
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-semibold">Hello, {{ Str::before(auth()->user()->name, ' ') }}</h2>
            <p class="text-sm text-slate-600">{{ now()->format('l, j F Y') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('app.ride') }}" class="btn btn-accent"><x-svg name="bolt" class="h-4 w-4" /> Book a ride now</a>
            <a href="{{ route('app.rides.search') }}" class="btn btn-primary"><x-svg name="search" class="h-4 w-4" /> Find a route seat</a>
            <a href="{{ route('app.rentals.search') }}" class="btn btn-outline"><x-svg name="key" class="h-4 w-4" /> Rent a vehicle</a>
        </div>
    </div>

    @if ($currentRide)
        <a href="{{ route('app.ride.show', $currentRide) }}" class="mb-4 flex items-center justify-between gap-4 rounded-2xl border border-brand-200 bg-brand-50 p-4 text-sm text-brand-900">
            <span class="flex items-center gap-3"><x-svg name="bolt" class="h-5 w-5" /> You have a ride in progress: <strong class="capitalize">{{ str_replace('_', ' ', $currentRide->status) }}</strong></span>
            <span class="font-semibold underline">Open ride</span>
        </a>
    @endif
    @if ($driverRide)
        <a href="{{ route('app.driver.console') }}" class="mb-4 flex items-center justify-between gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <span class="flex items-center gap-3"><x-svg name="car" class="h-5 w-5" /> You are driving a ride: <strong class="capitalize">{{ str_replace('_', ' ', $driverRide->status) }}</strong></span>
            <span class="font-semibold underline">Open console</span>
        </a>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([['wallet', 'Wallet balance', null, 'app.wallet'], ['ticket', 'Upcoming rides', $upcoming->count(), 'app.bookings.index'], ['calendar', 'Active plans', $plans, 'app.plans.index'], ['key', 'Open rentals', $rentals, 'app.rentals.mine']] as [$icon, $label, $value, $route])
            <a href="{{ route($route) }}" class="card flex items-center gap-4 transition hover:border-brand-300 hover:shadow-md">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-700"><x-svg :name="$icon" class="h-6 w-6" /></span>
                <div>
                    <p class="text-sm text-slate-500">{{ $label }}</p>
                    <p class="text-2xl font-semibold tabular-nums text-slate-900">@if ($value === null) @taka($balance) @else {{ $value }} @endif</p>
                </div>
            </a>
        @endforeach
    </div>

    @if ($driverProfile && $driverProfile->status !== 'approved' || $ownerProfiles->where('status', '!=', 'approved')->isNotEmpty())
        <a href="{{ route('app.verification') }}" class="mt-6 flex items-center justify-between gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <span class="flex items-center gap-3"><x-svg name="shield" /> Your application is waiting for documents or review.</span>
            <span class="font-semibold underline">Open verification</span>
        </a>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <section>
            <h3 class="card-title mb-3">Your next ride</h3>
            @if ($next)
                <x-route-map :stops="$next->trip->routePlan->mapStops($next->trip->departure_at)" :from="$next->from_stop_id" :to="$next->to_stop_id" />
                <div class="card mt-4 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p class="font-semibold text-slate-900">{{ $next->fromStop->pickupPoint->name }} → {{ $next->toStop->pickupPoint->name }}</p>
                        <p class="text-sm text-slate-600">{{ $next->trip->departure_at->copy()->addMinutes($next->fromStop->offset_minutes)->format('D, j M · g:i A') }} · boarding code <span class="font-mono font-bold tracking-widest text-brand-700">{{ $next->boarding_code }}</span></p>
                    </div>
                    <a href="{{ route('app.bookings.show', $next) }}" class="btn btn-outline btn-sm">Open booking</a>
                </div>
            @else
                <div class="card text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-500"><x-svg name="map" class="h-7 w-7" /></span>
                    <p class="mt-4 font-semibold text-slate-900">No rides booked yet</p>
                    <p class="mt-1 text-sm text-slate-600">Search a route, or post the trip you need and let drivers see the demand.</p>
                    <div class="mt-5 flex justify-center gap-2">
                        <a href="{{ route('app.rides.search') }}" class="btn btn-primary btn-sm">Find a ride</a>
                        <a href="{{ route('app.commute.index') }}" class="btn btn-outline btn-sm">Post a request</a>
                    </div>
                </div>
            @endif
        </section>

        <section class="space-y-6">
            <div class="card">
                <h3 class="card-title">Upcoming rides</h3>
                <ul class="mt-3 divide-y divide-slate-100">
                    @forelse ($upcoming as $booking)
                        <li class="flex items-center justify-between gap-3 py-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900">{{ $booking->trip->routePlan->title }}</p>
                                <p class="text-xs text-slate-500">{{ $booking->trip->departure_at->format('D, j M · g:i A') }}</p>
                            </div>
                            <a href="{{ route('app.bookings.show', $booking) }}" class="text-sm font-semibold text-brand-700">View</a>
                        </li>
                    @empty
                        <li class="py-3 text-sm text-slate-500">Nothing booked.</li>
                    @endforelse
                </ul>
            </div>

            @if ($driving->isNotEmpty())
                <div class="card">
                    <h3 class="card-title">Trips you are driving</h3>
                    <ul class="mt-3 divide-y divide-slate-100">
                        @foreach ($driving as $trip)
                            <li class="flex items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-slate-900">{{ $trip->routePlan->title }}</p>
                                    <p class="text-xs text-slate-500">{{ $trip->departure_at->format('D, j M · g:i A') }} · {{ $trip->seats_booked }}/{{ $trip->seats_total }} seats</p>
                                </div>
                                <a href="{{ route('app.driver.trip', $trip) }}" class="text-sm font-semibold text-brand-700">Open</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @unless (auth()->user()->hasAnyRole(['driver', 'hired_driver', 'fleet_owner', 'rental_owner']))
                <div class="rounded-2xl bg-slate-900 p-6 text-white">
                    <h3 class="font-semibold text-white">Have a vehicle?</h3>
                    <p class="mt-1 text-sm text-slate-300">Share your seats on your own route, run a fleet, or rent out a car, bike or cycle.</p>
                    <a href="{{ route('app.verification') }}" class="btn btn-accent btn-sm mt-4">Start earning</a>
                </div>
            @endunless
        </section>
    </div>
@endsection
