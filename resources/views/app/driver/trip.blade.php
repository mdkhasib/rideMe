@extends('layouts.app')
@section('title', $trip->routePlan->title)
@section('content')
    @php $plan = $trip->routePlan; $act = fn (string $action) => route('app.driver.act', [$trip, $action]); @endphp
    <a href="{{ route('app.driver.trips', ['date' => $trip->date->toDateString()]) }}" class="mb-4 inline-flex items-center gap-1 text-sm font-medium text-slate-500 hover:text-slate-900">&larr; My trips</a>

    <div class="card mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2"><x-status :value="$trip->status" /><span class="text-sm text-slate-600">{{ $trip->departure_at->format('l, j F · g:i A') }}</span></div>
            <p class="mt-1 text-sm text-slate-600">{{ $trip->vehicle->model }} {{ $trip->vehicle->plate }} · {{ $trip->seats_booked }} of {{ $trip->seats_total }} seats booked</p>
        </div>
        <div class="flex flex-wrap gap-2" x-data="{ cancelling: false }">
            @if ($trip->status === 'confirmed')
                <form method="POST" action="{{ $act('start') }}">@csrf <button class="btn btn-primary">Start trip</button></form>
            @endif
            @if ($trip->status === 'in_progress')
                <form method="POST" action="{{ $act('location') }}" onsubmit="event.preventDefault(); submitWithLocation(this)">@csrf <input type="hidden" name="lat"><input type="hidden" name="lng"><button class="btn btn-outline"><x-svg name="pin" class="h-4 w-4" /> Share my location</button></form>
                <form method="POST" action="{{ $act('complete') }}" onsubmit="return confirm('Finish this trip? Passengers who never boarded are marked as no-shows.')">@csrf <button class="btn btn-primary">Complete trip</button></form>
            @endif
            @if (in_array($trip->status, ['scheduled', 'confirmed'], true))
                <button type="button" class="btn btn-ghost text-red-600" @click="cancelling = !cancelling">Cancel trip</button>
                <form x-show="cancelling" x-cloak method="POST" action="{{ $act('cancel') }}" class="flex w-full gap-2">@csrf <input name="reason" class="input" placeholder="Reason (passengers are refunded in full)" required><button class="btn btn-danger">Confirm</button></form>
            @endif
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-[1fr_1.2fr]">
        <x-route-map :stops="$plan->mapStops($trip->departure_at)" height="h-96" class="self-start" />

        <div class="space-y-4">
            @foreach ($plan->stops as $stop)
                @php $pickups = $bookings->where('from_stop_id', $stop->id); $drops = $bookings->where('to_stop_id', $stop->id); @endphp
                <div class="card">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold text-white {{ $loop->first || $loop->last ? 'bg-brand-600' : 'bg-slate-700' }}">{{ chr(64 + $loop->iteration) }}</span>
                            <div><p class="font-semibold text-slate-900">{{ $stop->pickupPoint->name }}</p><p class="text-xs text-slate-500">{{ $trip->departure_at->copy()->addMinutes($stop->offset_minutes)->format('g:i A') }} · {{ $pickups->count() }} on, {{ $drops->count() }} off</p></div>
                        </div>
                        @if (isset($arrivals[$stop->id]))
                            <span class="badge badge-green">Arrived {{ \Illuminate\Support\Carbon::parse($arrivals[$stop->id])->format('g:i A') }}</span>
                        @elseif ($trip->status === 'in_progress')
                            <form method="POST" action="{{ route('app.driver.arrive', [$trip, $stop]) }}">@csrf <button class="btn btn-outline btn-sm">I have arrived</button></form>
                        @endif
                    </div>
                    @foreach ($pickups as $booking)
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3">
                            <div class="text-sm">
                                <p class="font-medium text-slate-900">{{ $booking->user->name }} <x-status :value="$booking->status" /></p>
                                <p class="text-xs text-slate-500">{{ $booking->seats }} {{ Str::plural('seat', $booking->seats) }}{{ $booking->seatsTaken->isNotEmpty() ? ' ('.$booking->seatsTaken->pluck('seat_label')->implode(', ').')' : '' }} · <a href="tel:{{ $booking->user->phone }}" class="font-semibold text-brand-700">{{ $booking->user->phone }}</a>@if ($booking->payment_method === 'cash') · <strong class="text-amber-700">collect @taka($booking->fare_total) cash</strong> @endif</p>
                            </div>
                            @if ($trip->status === 'in_progress' && $booking->status === 'confirmed')
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('app.driver.board', [$trip, $booking]) }}" class="flex gap-2">@csrf <input name="code" inputmode="numeric" placeholder="Code" class="input w-24 text-center font-mono" required aria-label="Boarding code"><button class="btn btn-primary btn-sm">Board</button></form>
                                    <form method="POST" action="{{ route('app.driver.no-show', [$trip, $booking]) }}">@csrf <button class="btn btn-ghost btn-sm">No-show</button></form>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
@endsection
