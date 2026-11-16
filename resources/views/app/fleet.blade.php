@extends('layouts.app')
@section('title', $fleet->name)
@section('content')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([['Net earnings (30 days)', $earnings['net'], true], ['Fares collected', $earnings['fares'], true], ['Commission', $earnings['commission'], true], ['Vehicles', $fleet->vehicles->count(), false]] as [$label, $value, $money])
            <div class="card"><p class="text-sm text-slate-500">{{ $label }}</p><p class="mt-1 text-2xl font-semibold text-slate-900">@if ($money) @taka($value) @else {{ $value }} @endif</p></div>
        @endforeach
    </div>

    <section class="card mt-6 overflow-x-auto p-0 sm:p-0">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-5">
            <h2 class="card-title">Operations on {{ $date->format('l, j F') }}</h2>
            <form method="GET"><input type="date" name="date" value="{{ $date->toDateString() }}" class="input" onchange="this.form.submit()" aria-label="Day"></form>
        </div>
        <table class="table mt-3">
            <thead><tr><th>Departure</th><th>Route</th><th>Driver</th><th>Vehicle</th><th>Seats</th><th>Status</th><th>On time</th><th>Position</th></tr></thead>
            <tbody>
                @forelse ($operations as $trip)
                    <tr>
                        <td class="whitespace-nowrap">{{ $trip['departure_at']->format('g:i A') }}</td>
                        <td class="font-medium text-slate-900">{{ $trip['route'] }}<span class="block text-xs font-normal text-slate-500">{{ $trip['service_type'] }}</span></td>
                        <td>{{ $trip['driver']['name'] }}<span class="block text-xs text-slate-500">{{ $trip['driver']['phone'] }}</span></td>
                        <td>{{ $trip['vehicle']['model'] }}<span class="block text-xs text-slate-500">{{ $trip['vehicle']['plate'] }}</span></td>
                        <td><span class="font-semibold text-slate-900">{{ $trip['seats_booked'] }}</span>/{{ $trip['seats_total'] }}</td>
                        <td><x-status :value="$trip['status']" /></td>
                        <td>{{ $trip['arrived_on_time'] === null ? '—' : ($trip['arrived_on_time'] ? 'Yes' : 'Late') }}</td>
                        <td>@if ($trip['last_location']) <a class="font-semibold text-brand-700" target="_blank" rel="noopener" href="https://www.google.com/maps?q={{ $trip['last_location']->lat }},{{ $trip['last_location']->lng }}">Map</a> @else — @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-slate-500">No trips that day.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2 class="card-title">Drivers</h2>
            <form method="POST" action="{{ route('app.fleet.drivers.add') }}" class="mt-3 flex gap-2">@csrf <input name="phone" placeholder="Verified driver’s mobile number" class="input" required><button class="btn btn-primary">Add</button></form>
            <ul class="mt-4 divide-y divide-slate-100 text-sm">
                @forelse ($fleet->drivers->where('status', 'active') as $member)
                    <li class="flex items-center justify-between gap-3 py-3">
                        <span><span class="font-medium text-slate-900">{{ $member->user->name }}</span><span class="block text-xs text-slate-500">{{ $member->user->phone }} · earned @taka($earnings['by_driver'][$member->user_id] ?? 0)</span></span>
                        <form method="POST" action="{{ route('app.fleet.drivers.remove', $member->user) }}">@csrf @method('DELETE') <button class="text-xs font-semibold text-slate-500 hover:text-red-600">Remove</button></form>
                    </li>
                @empty
                    <li class="py-3 text-slate-500">No drivers yet. Drivers register as “Hired driver” and you add them by phone once verified.</li>
                @endforelse
            </ul>
        </section>
        <section class="card">
            <div class="flex items-center justify-between"><h2 class="card-title">Vehicles</h2><a href="{{ route('app.verification') }}" class="text-sm font-semibold text-brand-700">Add vehicle</a></div>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @forelse ($fleet->vehicles as $vehicle)
                    <li class="flex items-center justify-between gap-3 py-3"><span><span class="font-medium text-slate-900">{{ $vehicle->model }}</span><span class="block text-xs text-slate-500">{{ $vehicle->category->name }} · {{ $vehicle->plate }} · earned @taka($earnings['by_vehicle'][$vehicle->id] ?? 0)</span></span><x-status :value="$vehicle->status" /></li>
                @empty
                    <li class="py-3 text-slate-500">No vehicles yet.</li>
                @endforelse
            </ul>
            <a href="{{ route('app.routes.create') }}" class="btn btn-outline btn-sm mt-4">Post a route for a vehicle</a>
        </section>
    </div>
@endsection
