@extends('layouts.app')
@section('title', 'Booking #'.$booking->id)
@section('content')
    @php $trip = $booking->trip; $plan = $trip->routePlan; @endphp
    <a href="{{ route('app.bookings.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-medium text-slate-500 hover:text-slate-900">&larr; My bookings</a>

    <div class="grid gap-6 lg:grid-cols-[1.5fr_1fr]">
        <div class="space-y-6">
            <x-route-map :stops="$plan->mapStops($trip->departure_at)" :from="$booking->from_stop_id" :to="$booking->to_stop_id" :live="$lastLocation ? ['lat' => $lastLocation->lat, 'lng' => $lastLocation->lng] : null" height="h-96" />
            @if ($lastLocation)
                <p class="-mt-3 text-xs text-slate-500">Vehicle position updated {{ $lastLocation->recorded_at->diffForHumans() }}. <a class="font-semibold text-brand-700" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $lastLocation->lat }},{{ $lastLocation->lng }}">See it on Google Maps</a></p>
            @endif
            <div class="card">
                <h2 class="card-title">{{ $plan->title }}</h2>
                <p class="text-sm text-slate-600">{{ $trip->departure_at->format('l, j F Y') }}</p>
                <div class="mt-5"><x-stops :stops="$plan->stops" :departure="$trip->departure_at" :from="$booking->from_stop_id" :to="$booking->to_stop_id" /></div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="card">
                <div class="flex items-center justify-between"><h2 class="card-title">Your booking</h2><x-status :value="$booking->status" /></div>
                @if ($live)
                    <div class="mt-4 rounded-2xl bg-brand-50 p-5 text-center">
                        <p class="text-xs font-semibold uppercase tracking-wide text-brand-700">Boarding code</p>
                        <p class="mt-1 font-mono text-4xl font-bold tracking-[0.3em] text-brand-800">{{ $booking->boarding_code }}</p>
                        <p class="mt-2 text-xs text-slate-500">Give this to the driver when you board. Ticket: <span class="break-all font-mono">{{ $booking->ticket_code }}</span></p>
                    </div>
                @endif
                <dl class="mt-5 space-y-2.5 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">Get on</dt><dd class="text-right font-medium text-slate-900">{{ $booking->fromStop->pickupPoint->name }} · {{ $trip->departure_at->copy()->addMinutes($booking->fromStop->offset_minutes)->format('g:i A') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Get off</dt><dd class="text-right font-medium text-slate-900">{{ $booking->toStop->pickupPoint->name }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Seats</dt><dd class="font-medium text-slate-900">{{ $booking->seats }}{{ $booking->seatsTaken->isNotEmpty() ? ' ('.$booking->seatsTaken->pluck('seat_label')->implode(', ').')' : '' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Fare</dt><dd class="font-medium text-slate-900">@taka($booking->fare_total)</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Payment</dt><dd class="font-medium capitalize text-slate-900">{{ $booking->payment_method }} · {{ $booking->payment_status }}</dd></div>
                    @if ($booking->refunded_amount) <div class="flex justify-between"><dt class="text-slate-500">Refunded</dt><dd class="font-medium text-slate-900">@taka($booking->refunded_amount)</dd></div> @endif
                </dl>
            </div>

            <div class="card">
                <h2 class="card-title">Driver and vehicle</h2>
                <p class="mt-3 font-medium text-slate-900">{{ $trip->driver->name }}</p>
                <p class="text-sm text-slate-600">{{ $trip->vehicle->model }} · {{ $trip->vehicle->plate }}</p>
                @if ($live) <a href="tel:{{ $trip->driver->phone }}" class="btn btn-outline btn-sm mt-3"><x-svg name="phone" class="h-4 w-4" /> {{ $trip->driver->phone }}</a> @endif
            </div>

            @if ($live)
                <div class="card space-y-3">
                    <form method="POST" action="{{ route('app.bookings.share', $booking) }}">@csrf <button class="btn btn-outline w-full"><x-svg name="map" class="h-4 w-4" /> Share live trip with family</button></form>
                    @if ($booking->status === 'confirmed' && ! $booking->subscription_id)
                        <form method="POST" action="{{ route('app.bookings.cancel', $booking) }}" onsubmit="return confirm('Cancel this booking?')">@csrf <button class="btn btn-ghost w-full text-red-600">Cancel booking</button></form>
                    @elseif ($booking->subscription_id)
                        <a href="{{ route('app.plans.index') }}" class="btn btn-ghost w-full">Skip this day from your plan</a>
                    @endif
                </div>
            @endif

            @if ($booking->status === 'completed' && ! $rated)
                <form method="POST" action="{{ route('app.bookings.rate', $booking) }}" class="card space-y-3" x-data="{ stars: 5 }">
                    @csrf
                    <h2 class="card-title">Rate your driver</h2>
                    <input type="hidden" name="stars" :value="stars">
                    <div class="flex gap-1">
                        @for ($i = 1; $i <= 5; $i++)
                            <button type="button" @click="stars = {{ $i }}" aria-label="{{ $i }} stars"><x-svg name="star" class="h-8 w-8" ::class="stars >= {{ $i }} ? 'fill-accent-400 text-accent-400' : 'text-slate-300'" /></button>
                        @endfor
                    </div>
                    <textarea name="comment" rows="2" class="input" placeholder="Anything to add? (optional)"></textarea>
                    <button class="btn btn-primary">Send rating</button>
                </form>
            @endif
        </div>
    </div>
@endsection
