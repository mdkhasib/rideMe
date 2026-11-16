@extends('layouts.app')
@section('title', 'Find a ride')
@section('content')
    <form method="GET" action="{{ route('app.rides.search') }}" class="card grid gap-4 md:grid-cols-2 lg:grid-cols-[1fr_1fr_auto_auto_auto_auto] lg:items-end">
        <div>
            <label for="from" class="label">From</label>
            <select id="from" name="from_area_id" class="input" required>
                <option value="">Pickup area</option>
                @foreach ($areas as $area)
                    <option value="{{ $area->id }}" @selected((int) request('from_area_id') === $area->id)>{{ $area->name }}, {{ $area->city->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="to" class="label">To</label>
            <select id="to" name="to_area_id" class="input" required>
                <option value="">Drop area</option>
                @foreach ($areas as $area)
                    <option value="{{ $area->id }}" @selected((int) request('to_area_id') === $area->id)>{{ $area->name }}, {{ $area->city->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="date" class="label">Date</label>
            <input id="date" type="date" name="date" value="{{ request('date', today()->toDateString()) }}" min="{{ today()->toDateString() }}" class="input" required>
        </div>
        <div>
            <label for="service" class="label">Service</label>
            <select id="service" name="service_type" class="input">
                <option value="">Any</option>
                @foreach (['commute' => 'Car or bike', 'bus' => 'Bus', 'intercity' => 'Intercity'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('service_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="max_fare" class="label">Max fare ৳</label>
            <input id="max_fare" type="number" name="max_fare" value="{{ request('max_fare') }}" min="1" class="input w-28" placeholder="Any">
        </div>
        <button type="submit" class="btn btn-primary"><x-svg name="search" class="h-4 w-4" /> Search</button>
    </form>

    @if ($results !== null)
        <p class="mt-6 text-sm text-slate-600">{{ $results->count() }} {{ Str::plural('trip', $results->count()) }} found, best punctuality first.</p>
        <div class="mt-3 space-y-4">
            @forelse ($results as $trip)
                <article class="card grid gap-5 transition hover:border-brand-300 hover:shadow-md md:grid-cols-[1fr_auto] md:items-center">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge badge-blue">{{ $trip['service_type'] }}</span>
                            <span class="badge badge-gray">{{ $trip['vehicle']['category'] }} · {{ $trip['vehicle']['model'] }}</span>
                            @if ($trip['women_only']) <span class="badge badge-amber">Women only</span> @endif
                            @foreach ($trip['plans'] as $period => $price) <span class="badge badge-green">{{ $period }} plan</span> @endforeach
                        </div>
                        <h3 class="mt-2 text-lg font-semibold">{{ $trip['title'] }}</h3>
                        <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                            <span><span class="text-slate-500">Get on</span> <strong class="text-slate-900">{{ $trip['from_stop']['name'] }}</strong> · {{ \Illuminate\Support\Carbon::parse($trip['from_stop']['time'])->format('g:i A') }}</span>
                            <x-svg name="arrow" class="h-4 w-4 text-slate-400" />
                            <span><span class="text-slate-500">Get off</span> <strong class="text-slate-900">{{ $trip['to_stop']['name'] }}</strong> · {{ \Illuminate\Support\Carbon::parse($trip['to_stop']['time'])->format('g:i A') }}</span>
                        </div>
                        <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                            <span class="flex items-center gap-1"><x-svg name="user" class="h-3.5 w-3.5" /> {{ $trip['driver']['name'] }}</span>
                            <span class="flex items-center gap-1"><x-svg name="star" class="h-3.5 w-3.5 text-accent-500" /> {{ $trip['driver']['rating'] > 0 ? number_format($trip['driver']['rating'], 1) : 'New' }}</span>
                            @if ($trip['driver']['punctuality'] !== null) <span class="flex items-center gap-1"><x-svg name="clock" class="h-3.5 w-3.5" /> on time {{ round($trip['driver']['punctuality']) }}%</span> @endif
                        </p>
                    </div>
                    <div class="flex items-center justify-between gap-6 md:flex-col md:items-end">
                        <div class="md:text-right">
                            <p class="text-2xl font-semibold text-slate-900">@taka($trip['fare'])</p>
                            <p class="text-xs text-slate-500">per seat · {{ $trip['seats_left'] }} left</p>
                        </div>
                        <a href="{{ route('app.rides.trip', ['trip' => $trip['trip_id'], 'from' => $trip['from_stop']['id'], 'to' => $trip['to_stop']['id']]) }}" class="btn btn-primary">View route &amp; book</a>
                    </div>
                </article>
            @empty
                <div class="card text-center">
                    <p class="font-semibold text-slate-900">No trips on that route for this date</p>
                    <p class="mt-1 text-sm text-slate-600">Try another date, or post a ride request so drivers see there is demand.</p>
                    <a href="{{ route('app.commute.index') }}" class="btn btn-outline btn-sm mt-4">Post a ride request</a>
                </div>
            @endforelse
        </div>
    @else
        <div class="mt-6 rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500">Choose where you are going to see the cars, bikes and buses on that route.</div>
    @endif
@endsection
