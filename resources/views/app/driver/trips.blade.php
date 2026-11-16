@extends('layouts.app')
@section('title', 'My trips')
@section('content')
    <form method="GET" class="mb-5 flex items-end gap-3">
        <div><label class="label" for="date">Day</label><input id="date" type="date" name="date" value="{{ $date->toDateString() }}" class="input" onchange="this.form.submit()"></div>
    </form>
    <div class="grid gap-6 lg:grid-cols-[1.5fr_1fr]">
        <div class="space-y-4">
            @forelse ($trips as $trip)
                <a href="{{ route('app.driver.trip', $trip) }}" class="card flex flex-wrap items-center justify-between gap-4 transition hover:border-brand-300 hover:shadow-md">
                    <div>
                        <div class="flex items-center gap-2"><x-status :value="$trip->status" /><span class="badge badge-blue">{{ $trip->routePlan->service_type }}</span></div>
                        <h2 class="mt-2 font-semibold text-slate-900">{{ $trip->routePlan->title }}</h2>
                        <p class="text-sm text-slate-600">{{ $trip->departure_at->format('g:i A') }} · {{ $trip->vehicle->model }} {{ $trip->vehicle->plate }}</p>
                    </div>
                    <div class="text-right"><p class="text-2xl font-semibold text-slate-900">{{ $trip->seats_booked }}<span class="text-base text-slate-400">/{{ $trip->seats_total }}</span></p><p class="text-xs text-slate-500">seats booked</p></div>
                </a>
            @empty
                <div class="card text-center text-sm text-slate-500">No trips on {{ $date->format('l, j F') }}.</div>
            @endforelse
        </div>
        <div class="card self-start">
            <h2 class="card-title">Coming up with passengers</h2>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @forelse ($upcoming as $trip)
                    <li class="flex items-center justify-between gap-3 py-2.5"><span><span class="font-medium text-slate-900">{{ $trip->routePlan->title }}</span><span class="block text-xs text-slate-500">{{ $trip->departure_at->format('D j M, g:i A') }} · {{ $trip->seats_booked }} booked</span></span><a href="{{ route('app.driver.trip', $trip) }}" class="font-semibold text-brand-700">Open</a></li>
                @empty
                    <li class="py-2.5 text-slate-500">No bookings yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endsection
