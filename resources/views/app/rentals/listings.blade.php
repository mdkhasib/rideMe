@extends('layouts.app')
@section('title', 'My rental listings')
@section('content')
    <div class="grid gap-6 lg:grid-cols-[1fr_1.4fr]">
        <form method="POST" action="{{ route('app.listings.store') }}" class="card space-y-4 self-start">
            @csrf
            <h2 class="card-title">List a vehicle for rent</h2>
            @if ($vehicles->isEmpty())
                <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">You have no verified vehicle free to list. <a href="{{ route('app.verification') }}" class="font-semibold underline">Add a vehicle and its papers</a>.</p>
            @endif
            <div><label class="label" for="vehicle">Vehicle</label><select id="vehicle" name="vehicle_id" class="input" required>@foreach ($vehicles as $vehicle) <option value="{{ $vehicle->id }}">{{ $vehicle->model }} ({{ $vehicle->category->name }})</option> @endforeach</select></div>
            <div class="grid grid-cols-2 gap-4">
                <div><label class="label" for="lcity">City</label><select id="lcity" name="city_id" class="input" required>@foreach ($cities as $city) <option value="{{ $city->id }}">{{ $city->name }}</option> @endforeach</select></div>
                <div><label class="label" for="lmode">Offered</label><select id="lmode" name="mode" class="input"><option value="both">With driver or self-drive</option><option value="with_driver">With driver only</option><option value="self_drive">Self-drive only</option></select></div>
            </div>
            <div class="grid grid-cols-3 gap-4">
                <div><label class="label" for="ph">Per hour ৳</label><input id="ph" type="number" name="price_per_hour" value="{{ old('price_per_hour') }}" min="1" class="input" required></div>
                <div><label class="label" for="pd">Per day ৳</label><input id="pd" type="number" name="price_per_day" value="{{ old('price_per_day') }}" min="1" class="input" required></div>
                <div><label class="label" for="dep">Deposit ৳</label><input id="dep" type="number" name="deposit" value="{{ old('deposit', 0) }}" min="0" class="input"></div>
            </div>
            <div><label class="label" for="addr">Pickup address</label><input id="addr" name="pickup_address" value="{{ old('pickup_address') }}" class="input" required></div>
            <div><label class="label" for="rules">Rules for renters</label><textarea id="rules" name="rules" rows="2" class="input">{{ old('rules') }}</textarea></div>
            <p class="help">Prices must be inside the rental limits RideMe publishes for the vehicle type. Bicycles are self-ride only.</p>
            <button class="btn btn-primary w-full" @disabled($vehicles->isEmpty())>Publish listing</button>
        </form>

        <div class="space-y-4">
            @forelse ($listings as $listing)
                <div class="card flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2"><x-status :value="$listing->status" /><span class="badge badge-blue">{{ $listing->vehicle->category->name }}</span></div>
                        <h3 class="mt-2 font-semibold text-slate-900">{{ $listing->vehicle->model }}</h3>
                        <p class="text-sm text-slate-600">@taka($listing->price_per_hour)/h · @taka($listing->price_per_day)/day · deposit @taka($listing->deposit) · {{ $listing->city->name }}</p>
                    </div>
                    <form method="POST" action="{{ route('app.listings.toggle', $listing) }}">@csrf <button class="btn btn-outline btn-sm">{{ $listing->status === 'active' ? 'Pause' : 'Activate' }}</button></form>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500">Your listings appear here.</div>
            @endforelse
            <a href="{{ route('app.rental-requests') }}" class="btn btn-outline">See rental requests</a>
        </div>
    </div>
@endsection
