@extends('layouts.app')
@section('title', 'Post a route')
@section('content')
    @if ($vehicles->isEmpty())
        <div class="card text-center">
            <p class="font-semibold text-slate-900">You need a verified vehicle first</p>
            <a href="{{ route('app.verification') }}" class="btn btn-primary btn-sm mt-4">Add a vehicle and its papers</a>
        </div>
    @else
        @if ($prefill)
            <div class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <x-svg name="chart" class="mt-0.5 h-5 w-5 shrink-0" />
                <p><strong>Started from passenger demand:</strong> {{ $prefill['note'] }}. The stops, time and days below are a suggestion. Add pickup points on the way, set your fare and post it.</p>
            </div>
        @endif
        <form method="POST" action="{{ route('app.routes.store') }}" class="grid gap-6 lg:grid-cols-[1.3fr_1fr]">
            @csrf
            @if ($prefill && $prefill['assignment']) <input type="hidden" name="demand_assignment_id" value="{{ $prefill['assignment'] }}"> @endif
            <div class="space-y-6">
                <div class="card space-y-4">
                    <h2 class="card-title">Vehicle and service</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label class="label" for="vehicle">Vehicle</label><select id="vehicle" name="vehicle_id" class="input" required>@foreach ($vehicles as $vehicle) <option value="{{ $vehicle->id }}" @selected((int) old('vehicle_id') === $vehicle->id)>{{ $vehicle->model }} · {{ $vehicle->category->name }} · {{ $vehicle->seats }} seats{{ $vehicle->fleet_id ? ' · fleet' : '' }}</option> @endforeach</select></div>
                        <div><label class="label" for="service">Service</label><select id="service" name="service_type" class="input">@foreach (['commute' => 'City ride (car or bike)', 'bus' => 'City bus (bus or microbus)', 'intercity' => 'Intercity'] as $value => $label) <option value="{{ $value }}" @selected(old('service_type') === $value)>{{ $label }}</option> @endforeach</select></div>
                    </div>
                    @if ($fleetDrivers->isNotEmpty())
                        <div><label class="label" for="driver">Driver (for fleet vehicles)</label><select id="driver" name="driver_user_id" class="input"><option value="">—</option>@foreach ($fleetDrivers as $member) <option value="{{ $member->user_id }}" @selected((int) old('driver_user_id') === $member->user_id)>{{ $member->user->name }} · {{ $member->user->phone }}</option> @endforeach</select></div>
                    @endif
                </div>

                <div class="card" x-data="stopBuilder(@js(array_values(old('stops', $prefill['stops'] ?? []))))">
                    <h2 class="card-title">Stops, in order</h2>
                    <p class="text-sm text-slate-600">The first stop is where the trip starts; the last is where it ends. Minutes are counted from the start.</p>
                    <div class="mt-4 space-y-3">
                        <template x-for="(stop, index) in stops" :key="index">
                            <div class="flex items-end gap-3">
                                <span class="mb-2.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-800 text-xs font-bold text-white" x-text="String.fromCharCode(65 + index)"></span>
                                <div class="flex-1">
                                    <label class="label text-xs" x-text="index === 0 ? 'Start' : (index === stops.length - 1 ? 'End' : 'Pickup point')"></label>
                                    <select class="input" :name="`stops[${index}][pickup_point_id]`" x-model="stop.pickup_point_id" required>
                                        <option value="">Choose a pickup point</option>
                                        @foreach ($points->groupBy(fn ($p) => $p->area->city->name) as $city => $cityPoints)
                                            <optgroup label="{{ $city }}">@foreach ($cityPoints as $point) <option value="{{ $point->id }}">{{ $point->name }} ({{ $point->area->name }})</option> @endforeach</optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="w-28" x-show="index > 0">
                                    <label class="label text-xs">Minutes</label>
                                    <input type="number" class="input" :name="`stops[${index}][offset_minutes]`" x-model.number="stop.offset_minutes" min="1">
                                </div>
                                <button type="button" class="btn btn-ghost btn-sm mb-1" @click="remove(index)" x-show="stops.length > 2" aria-label="Remove stop"><x-svg name="x" class="h-4 w-4" /></button>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="btn btn-outline btn-sm mt-4" @click="add()">+ Add a stop</button>
                </div>

                <div class="card space-y-4">
                    <h2 class="card-title">When</h2>
                    <fieldset>
                        <legend class="label">Days it runs</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $day)
                                <label class="cursor-pointer rounded-lg border border-slate-300 px-3 py-1.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50 has-checked:text-brand-800"><input type="checkbox" name="days_of_week[]" value="{{ $i + 1 }}" class="sr-only" @checked(in_array($i + 1, old('days_of_week', $prefill['days'] ?? [7, 1, 2, 3, 4])))> {{ $day }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div><label class="label" for="time">Departure time</label><input id="time" type="time" name="departure_time" value="{{ old('departure_time', $prefill['departure_time'] ?? '08:30') }}" class="input" required></div>
                        <div><label class="label" for="start">First day</label><input id="start" type="date" name="start_date" value="{{ old('start_date', today()->toDateString()) }}" min="{{ today()->toDateString() }}" class="input"></div>
                        <div><label class="label" for="end">Last day <span class="font-normal text-slate-400">(optional)</span></label><input id="end" type="date" name="end_date" value="{{ old('end_date') }}" class="input"></div>
                    </div>
                    <p class="help">Any time of day works. For a one-off trip, set the first and last day to the same date.</p>
                </div>
            </div>

            <div class="space-y-6">
                <div class="card space-y-4">
                    <h2 class="card-title">Seats and fare</h2>
                    <div class="grid grid-cols-2 gap-4">
                        <div><label class="label" for="seats">Seats offered</label><input id="seats" type="number" name="seats_offered" value="{{ old('seats_offered', 3) }}" min="1" class="input" required></div>
                        <div><label class="label" for="fare">Fare per seat ৳</label><input id="fare" type="number" name="fare_per_seat" value="{{ old('fare_per_seat') }}" min="1" class="input" required></div>
                    </div>
                    <div><label class="label" for="min">Run only if at least this many seats are booked</label><input id="min" type="number" name="min_seats_to_confirm" value="{{ old('min_seats_to_confirm', 1) }}" min="1" class="input"></div>
                    <p class="help">The fare must sit inside the per-kilometre limits for your vehicle. See <a href="{{ route('services') }}" target="_blank" class="font-semibold text-brand-700">the published limits</a>.</p>
                    @if (auth()->user()->gender === 'female' || $fleetDrivers->isNotEmpty())
                        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="women_only" value="1" class="rounded border-slate-300 text-brand-600" @checked(old('women_only'))> Women-only route (female driver required)</label>
                    @endif
                </div>
                <div class="card space-y-4">
                    <h2 class="card-title">Plans <span class="text-sm font-normal text-slate-500">(optional)</span></h2>
                    <p class="text-sm text-slate-600">Leave a plan empty to not offer it. A plan must cost less than paying day by day.</p>
                    <div class="grid grid-cols-3 gap-3">
                        @foreach (['weekly', 'monthly', 'yearly'] as $period)
                            <div><label class="label text-xs capitalize">{{ $period }} ৳</label><input type="number" name="{{ $period }}_price" value="{{ old($period.'_price') }}" min="1" class="input"></div>
                        @endforeach
                    </div>
                </div>
                <div class="card space-y-4">
                    <h2 class="card-title">Luggage <span class="text-sm font-normal text-slate-500">(intercity)</span></h2>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="label text-xs">Included kg</label><input type="number" name="luggage_kg_included" value="{{ old('luggage_kg_included', 0) }}" min="0" class="input"></div>
                        <div><label class="label text-xs">Fee per extra kg ৳</label><input type="number" name="extra_luggage_fee_per_kg" value="{{ old('extra_luggage_fee_per_kg', 0) }}" min="0" class="input"></div>
                    </div>
                </div>
                <button class="btn btn-primary btn-lg w-full">Post route</button>
            </div>
        </form>
    @endif
@endsection
