@extends('layouts.app')
@section('title', 'Rent a vehicle')
@section('content')
    <form method="GET" class="card grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_1fr_1fr_auto] lg:items-end">
        <div><label class="label" for="city">City</label><select id="city" name="city_id" class="input"><option value="">Any</option>@foreach ($cities as $city) <option value="{{ $city->id }}" @selected((int) request('city_id') === $city->id)>{{ $city->name }}</option> @endforeach</select></div>
        <div><label class="label" for="category">Vehicle</label><select id="category" name="category" class="input"><option value="">Any</option>@foreach (['car' => 'Car', 'bike' => 'Motorbike', 'cycle' => 'Bicycle', 'microbus' => 'Microbus'] as $value => $label) <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option> @endforeach</select></div>
        <div><label class="label" for="mode">How</label><select id="mode" name="mode" class="input"><option value="">Any</option><option value="with_driver" @selected(request('mode') === 'with_driver')>With driver</option><option value="self_drive" @selected(request('mode') === 'self_drive')>Self-drive</option></select></div>
        <div><label class="label" for="starts">From</label><input id="starts" type="datetime-local" name="starts_at" value="{{ request('starts_at') }}" class="input"></div>
        <div><label class="label" for="ends">Until</label><input id="ends" type="datetime-local" name="ends_at" value="{{ request('ends_at') }}" class="input"></div>
        <button class="btn btn-primary"><x-svg name="search" class="h-4 w-4" /> Search</button>
    </form>

    <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($listings as $listing)
            <article class="card flex flex-col transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md">
                <div class="flex h-28 items-center justify-center rounded-xl bg-gradient-to-br from-brand-50 to-slate-100 text-brand-700"><x-svg :name="$listing->vehicle->category->slug === 'car' ? 'car' : ($listing->vehicle->category->slug === 'microbus' ? 'bus' : 'bike')" class="h-14 w-14" /></div>
                <div class="mt-4 flex items-center gap-2"><span class="badge badge-blue">{{ $listing->vehicle->category->name }}</span><span class="badge badge-gray">{{ str_replace('_', ' ', $listing->mode === 'both' ? 'with driver or self-drive' : $listing->mode) }}</span></div>
                <h3 class="mt-2 text-lg font-semibold">{{ $listing->vehicle->model }}</h3>
                <p class="text-sm text-slate-600">{{ $listing->city->name }} · {{ $listing->pickup_address }}</p>
                <p class="mt-3 text-sm text-slate-700"><strong class="text-slate-900">@taka($listing->price_per_hour)</strong> / hour · <strong class="text-slate-900">@taka($listing->price_per_day)</strong> / day</p>
                @if ($listing->quote) <p class="mt-1 text-sm font-semibold text-brand-700">@taka($listing->quote) for your dates + @taka($listing->deposit) deposit</p> @endif
                <a href="{{ route('app.rentals.show', [$listing] + request()->only('starts_at', 'ends_at', 'mode')) }}" class="btn btn-outline mt-5">View and request</a>
            </article>
        @empty
            <div class="card col-span-full text-center text-sm text-slate-500">No vehicles match. Try other dates or another city.</div>
        @endforelse
    </div>
@endsection
