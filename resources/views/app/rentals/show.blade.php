@extends('layouts.app')
@section('title', $listing->vehicle->model)
@section('content')
    <a href="{{ route('app.rentals.search') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-medium text-slate-500 hover:text-slate-900">&larr; All rentals</a>
    <div class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <div class="space-y-6">
            <div class="card">
                <div class="flex items-center gap-2"><span class="badge badge-blue">{{ $listing->vehicle->category->name }}</span><span class="badge badge-green">Verified vehicle</span></div>
                <h2 class="mt-2 text-2xl font-semibold">{{ $listing->vehicle->model }}</h2>
                <p class="text-slate-600">{{ $listing->vehicle->colour }} {{ $listing->vehicle->plate ? '· '.$listing->vehicle->plate : '' }}</p>
                <dl class="mt-6 grid gap-4 text-sm sm:grid-cols-3">
                    <div class="rounded-xl bg-slate-50 p-4"><dt class="text-slate-500">Per hour</dt><dd class="text-lg font-semibold text-slate-900">@taka($listing->price_per_hour)</dd></div>
                    <div class="rounded-xl bg-slate-50 p-4"><dt class="text-slate-500">Per day</dt><dd class="text-lg font-semibold text-slate-900">@taka($listing->price_per_day)</dd></div>
                    <div class="rounded-xl bg-slate-50 p-4"><dt class="text-slate-500">Deposit</dt><dd class="text-lg font-semibold text-slate-900">@taka($listing->deposit)</dd></div>
                </dl>
                @if ($listing->rules) <h3 class="mt-6 font-semibold">Owner’s rules</h3><p class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ $listing->rules }}</p> @endif
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <iframe class="h-72 w-full" title="Pickup location" src="https://www.google.com/maps?q={{ urlencode($listing->pickup_address.', '.$listing->city->name) }}&output=embed"></iframe>
                <p class="border-t border-slate-200 px-4 py-3 text-sm"><x-svg name="pin" class="mr-1 inline h-4 w-4 text-brand-600" /> Pick up at <strong class="text-slate-900">{{ $listing->pickup_address }}, {{ $listing->city->name }}</strong></p>
            </div>
        </div>

        <div class="space-y-6">
            <form method="POST" action="{{ route('app.rentals.request', $listing) }}" class="card space-y-4">
                @csrf
                <h2 class="card-title">Request this vehicle</h2>
                <fieldset>
                    <legend class="label">How do you want it?</legend>
                    <div class="grid gap-2">
                        @foreach (['with_driver' => 'With a driver', 'self_drive' => $listing->vehicle->category->requires_licence ? 'Self-drive (verified licence needed)' : 'Self-ride (verified NID needed)'] as $mode => $label)
                            @if ($listing->allows($mode))
                                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="mode" value="{{ $mode }}" class="text-brand-600" @checked(old('mode', request('mode', $listing->mode === 'self_drive' ? 'self_drive' : 'with_driver')) === $mode) required> {{ $label }}</label>
                            @endif
                        @endforeach
                    </div>
                </fieldset>
                <div><label class="label" for="starts_at">From</label><input id="starts_at" type="datetime-local" name="starts_at" value="{{ old('starts_at', request('starts_at')) }}" class="input" required></div>
                <div><label class="label" for="ends_at">Until</label><input id="ends_at" type="datetime-local" name="ends_at" value="{{ old('ends_at', request('ends_at')) }}" class="input" required></div>
                <p class="help">The rent and deposit are taken from your wallet now and returned in full if the owner declines.</p>
                <button class="btn btn-primary btn-lg w-full">Send request</button>
                <a href="{{ route('app.verification') }}" class="block text-center text-xs font-semibold text-brand-700">Verify my NID and licence for self-drive</a>
            </form>
            <div class="card">
                <h2 class="card-title">Owner</h2>
                <p class="mt-2 font-medium text-slate-900">{{ $listing->owner->name }} <span class="badge badge-green ml-1">Verified</span></p>
                <p class="text-sm text-slate-600">{{ $listing->owner->rating_count ? number_format($listing->owner->rating_avg, 1).' ★ from '.$listing->owner->rating_count.' rentals' : 'New on RideMe' }}</p>
            </div>
        </div>
    </div>
@endsection
