@extends('layouts.app')
@section('title', 'Drive or earn with RideMe')
@section('content')
    @php
        $docLabel = fn (string $type) => ['nid' => 'NID', 'passport' => 'Passport', 'driving_licence' => 'Driving licence', 'registration' => 'Registration', 'fitness' => 'Fitness certificate', 'tax_token' => 'Tax token', 'insurance' => 'Insurance', 'route_permit' => 'Route permit', 'ownership_proof' => 'Ownership proof'][$type];
    @endphp
    <p class="mb-6 max-w-3xl text-sm text-slate-600">Apply to drive, run a fleet or rent out vehicles. Upload clear photos or PDFs (up to 5 MB). Our team reviews every document; you will see the result here and in your notifications.</p>

    {{-- A document list + upload form, reused for each thing being verified. --}}
    @php
        $uploader = function (string $for, $documents, array $types, array $extra = []) use ($docLabel) {
            return view('app.partials.documents', compact('for', 'documents', 'types', 'extra', 'docLabel'))->render();
        };
    @endphp

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Driver --}}
        <section class="card {{ $apply === 'driver' ? 'ring-2 ring-brand-500' : '' }}">
            <div class="flex items-center justify-between"><h2 class="card-title flex items-center gap-2"><x-svg name="car" class="text-brand-600" /> Driver</h2>@if ($driverProfile) <x-status :value="$driverProfile->status" /> @endif</div>
            @if ($driverProfile?->rejection_reason) <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $driverProfile->rejection_reason }}</p> @endif
            @if ($driverProfile?->status !== 'approved')
                <form method="POST" action="{{ route('app.verification.driver') }}" class="mt-4 flex items-end gap-3">
                    @csrf
                    <div class="flex-1">
                        <label class="label" for="driver_type">I will drive as</label>
                        <select id="driver_type" name="driver_type" class="input">
                            @foreach (['professional' => 'Professional driver — my own vehicle, full time', 'office_owner' => 'Office-going owner — sharing my commute', 'biker' => 'Biker — one passenger', 'hired' => 'Hired driver — for a fleet owner'] as $value => $label)
                                <option value="{{ $value }}" @selected($driverProfile?->driver_type === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn btn-primary">{{ $driverProfile ? 'Update' : 'Apply' }}</button>
                </form>
            @else
                <p class="mt-3 text-sm text-slate-600">Approved as <strong class="text-slate-900">{{ str_replace('_', ' ', $driverProfile->driver_type) }}</strong>. @if ($driverProfile->driver_type !== 'hired') <a href="{{ route('app.routes.create') }}" class="font-semibold text-brand-700">Post a route</a> @endif</p>
            @endif
            @if ($driverProfile)
                <p class="mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">Needed: NID or passport, and driving licence</p>
                {!! $uploader('driver_profile', $driverProfile->documents, ['nid', 'passport', 'driving_licence']) !!}
            @endif
        </section>

        {{-- Owners --}}
        @foreach (['fleet' => ['bus', 'Fleet owner', 'Run cars or buses with hired drivers and watch every trip.', 'fleet_owner'], 'rental' => ['key', 'Rental owner', 'Rent out a car, motorbike or bicycle by the hour or day.', 'rental_owner']] as $type => [$icon, $title, $text, $applyKey])
            @php $profile = $ownerProfiles->get($type); @endphp
            <section class="card {{ $apply === $applyKey ? 'ring-2 ring-brand-500' : '' }}">
                <div class="flex items-center justify-between"><h2 class="card-title flex items-center gap-2"><x-svg :name="$icon" class="text-brand-600" /> {{ $title }}</h2>@if ($profile) <x-status :value="$profile->status" /> @endif</div>
                <p class="mt-1 text-sm text-slate-600">{{ $text }}</p>
                @if ($profile?->rejection_reason) <p class="mt-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ $profile->rejection_reason }}</p> @endif
                @if ($profile?->status !== 'approved')
                    <form method="POST" action="{{ route('app.verification.owner') }}" class="mt-4 flex items-end gap-3">
                        @csrf
                        <input type="hidden" name="type" value="{{ $type }}">
                        <div class="flex-1"><label class="label">Business name <span class="font-normal text-slate-400">(optional)</span></label><input name="business_name" value="{{ $profile?->business_name }}" class="input"></div>
                        <button class="btn btn-primary">{{ $profile ? 'Update' : 'Apply' }}</button>
                    </form>
                @endif
                @if ($profile)
                    <p class="mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">Needed: NID or passport</p>
                    {!! $uploader('owner_profile', $profile->documents, ['nid', 'passport'], ['owner_type' => $type]) !!}
                @endif
            </section>
        @endforeach

        {{-- Identity for self-drive --}}
        <section class="card">
            <h2 class="card-title flex items-center gap-2"><x-svg name="user" class="text-brand-600" /> My identity (for self-drive rental)</h2>
            <p class="mt-1 text-sm text-slate-600">A verified NID or passport lets you rent a bicycle to ride yourself. Add a driving licence to self-drive cars and motorbikes.</p>
            {!! $uploader('user', $identity, ['nid', 'passport', 'driving_licence']) !!}
        </section>
    </div>

    {{-- Vehicles --}}
    <section class="card mt-6">
        <h2 class="card-title flex items-center gap-2"><x-svg name="doc" class="text-brand-600" /> My vehicles</h2>
        <form method="POST" action="{{ route('app.verification.vehicles') }}" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-6 lg:items-end" x-data="{ category: '{{ old('vehicle_category_id', $categories->first()->id) }}', classes: @js($categories->mapWithKeys(fn ($c) => [$c->id => $c->classes->map->only('id', 'name')])) }">
            @csrf
            <div><label class="label">Type</label><select name="vehicle_category_id" x-model="category" class="input">@foreach ($categories as $category) <option value="{{ $category->id }}">{{ $category->name }}</option> @endforeach</select></div>
            <div><label class="label">Class</label><select name="vehicle_class_id" class="input"><option value="">—</option><template x-for="item in classes[category] ?? []" :key="item.id"><option :value="item.id" x-text="item.name"></option></template></select></div>
            <div><label class="label">Model</label><input name="model" value="{{ old('model') }}" class="input" placeholder="Toyota Axio" required></div>
            <div><label class="label">Plate</label><input name="plate" value="{{ old('plate') }}" class="input" placeholder="Not for cycles"></div>
            <div><label class="label">Passenger seats</label><input type="number" name="seats" min="1" max="60" value="{{ old('seats') }}" class="input" placeholder="Default"></div>
            <button class="btn btn-primary">Add vehicle</button>
            @if (auth()->user()->hasRole('fleet_owner'))
                <label class="flex items-center gap-2 text-sm text-slate-700 lg:col-span-6"><input type="checkbox" name="for_fleet" value="1" class="rounded border-slate-300 text-brand-600" checked> Add to my fleet (driven by a hired driver)</label>
            @endif
        </form>

        <div class="mt-6 grid gap-4 lg:grid-cols-2">
            @forelse ($vehicles as $vehicle)
                <div class="rounded-2xl border border-slate-200 p-4">
                    <div class="flex items-center justify-between">
                        <p class="font-semibold text-slate-900">{{ $vehicle->model }} <span class="text-sm font-normal text-slate-500">{{ $vehicle->category->name }} {{ $vehicle->plate ? '· '.$vehicle->plate : '' }}{{ $vehicle->fleet_id ? ' · fleet' : '' }}</span></p>
                        <x-status :value="$vehicle->status" />
                    </div>
                    @if ($vehicle->rejection_reason) <p class="mt-2 text-sm text-red-700">{{ $vehicle->rejection_reason }}</p> @endif
                    {!! $uploader('vehicle', $vehicle->documents, $vehicle->category->requires_licence ? ['registration', 'fitness', 'tax_token', 'insurance', 'route_permit'] : ['ownership_proof'], ['vehicle_id' => $vehicle->id]) !!}
                </div>
            @empty
                <p class="text-sm text-slate-500">No vehicles yet.</p>
            @endforelse
        </div>
    </section>
@endsection
