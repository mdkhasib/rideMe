@extends('layouts.app')
@section('title', $plan->title)
@section('content')
    @php $selectable = $trip->vehicle->category->seat_selection; $open = $trip->isOpenForBooking(); @endphp
    <a href="{{ url()->previous() }}" class="mb-4 inline-flex items-center gap-1 text-sm font-medium text-slate-500 hover:text-slate-900">&larr; Back</a>

    <div class="grid gap-6 lg:grid-cols-[1.5fr_1fr]">
        <div class="space-y-6">
            <x-route-map :stops="$plan->mapStops($trip->departure_at)" :from="$from->id" :to="$to->id" height="h-96" />

            <div class="card">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge badge-blue">{{ $plan->service_type }}</span>
                    <x-status :value="$trip->status" />
                    @if ($plan->women_only) <span class="badge badge-amber">Women only</span> @endif
                </div>
                <h2 class="mt-2 text-xl font-semibold">{{ $plan->title }}</h2>
                <p class="text-sm text-slate-600">{{ $trip->departure_at->format('l, j F Y') }} · arrives within {{ $plan->arrival_window_minutes }} minutes of the time shown</p>
                <div class="mt-6"><x-stops :stops="$plan->stops" :departure="$trip->departure_at" :from="$from->id" :to="$to->id" /></div>
            </div>

            <div class="card flex flex-wrap items-center gap-4">
                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-brand-100 font-bold text-brand-800">{{ Str::substr($trip->driver->name, 0, 1) }}</span>
                <div class="flex-1">
                    <p class="font-semibold text-slate-900">{{ $trip->driver->name }} <span class="badge badge-green ml-1">Verified</span></p>
                    <p class="text-sm text-slate-600">{{ $trip->vehicle->model }} · {{ $trip->vehicle->colour ?: $trip->vehicle->category->name }}</p>
                </div>
                <div class="text-right text-sm">
                    <p class="flex items-center justify-end gap-1 font-semibold text-slate-900"><x-svg name="star" class="h-4 w-4 text-accent-500" /> {{ $trip->driver->rating_count ? number_format($trip->driver->rating_avg, 1).' ('.$trip->driver->rating_count.')' : 'New driver' }}</p>
                    @if ($trip->driver->driverProfile) <p class="text-slate-500">On time {{ round($trip->driver->driverProfile->punctuality_score) }}%</p> @endif
                </div>
            </div>
        </div>

        <div class="space-y-6">
            {{-- Changing the stops reloads the page with the new fare. --}}
            <form method="GET" action="{{ route('app.rides.trip', $trip) }}" class="card grid grid-cols-2 gap-3">
                <div>
                    <label for="from" class="label">Get on at</label>
                    <select id="from" name="from" class="input" onchange="this.form.submit()">
                        @foreach ($plan->stops->slice(0, -1) as $stop) <option value="{{ $stop->id }}" @selected($stop->id === $from->id)>{{ $stop->pickupPoint->name }}</option> @endforeach
                    </select>
                </div>
                <div>
                    <label for="to" class="label">Get off at</label>
                    <select id="to" name="to" class="input" onchange="this.form.submit()">
                        @foreach ($plan->stops->slice(1) as $stop) <option value="{{ $stop->id }}" @selected($stop->id === $to->id)>{{ $stop->pickupPoint->name }}</option> @endforeach
                    </select>
                </div>
            </form>

            <form method="POST" action="{{ route('app.rides.book', $trip) }}" class="card space-y-5" x-data="seatPicker(@js($taken))">
                @csrf
                <input type="hidden" name="from_stop_id" value="{{ $from->id }}">
                <input type="hidden" name="to_stop_id" value="{{ $to->id }}">
                <div class="flex items-end justify-between">
                    <div><p class="text-sm text-slate-500">Fare per seat</p><p class="text-3xl font-semibold text-slate-900">@taka($fare)</p></div>
                    <p class="text-sm text-slate-600">{{ $trip->seatsLeft() }} of {{ $trip->seats_total }} seats left</p>
                </div>

                @if ($selectable)
                    <div>
                        <p class="label">Choose your seats</p>
                        <div class="grid w-fit grid-cols-4 gap-2 rounded-2xl bg-slate-50 p-3">
                            @foreach ($trip->vehicle->seat_labels as $label)
                                <button type="button" @click="toggle('{{ $label }}')" :class="taken.includes('{{ $label }}') ? 'seat-taken' : (picked.includes('{{ $label }}') ? 'seat-picked' : '')" class="seat {{ $loop->iteration % 4 === 3 ? 'ml-4' : '' }}" :disabled="taken.includes('{{ $label }}')">{{ $label }}</button>
                            @endforeach
                        </div>
                        <template x-for="seat in picked" :key="seat"><input type="hidden" name="seat_labels[]" :value="seat"></template>
                        <p class="help">Selected: <span x-text="picked.length ? picked.join(', ') : 'none — the next free seat is given to you'"></span></p>
                    </div>
                @else
                    <div>
                        <label for="seats" class="label">Seats</label>
                        <select id="seats" name="seats" class="input">
                            @for ($i = 1; $i <= max(1, $trip->seatsLeft()); $i++) <option value="{{ $i }}">{{ $i }}</option> @endfor
                        </select>
                    </div>
                @endif

                @if ($plan->service_type === 'intercity')
                    <div>
                        <label for="luggage" class="label">Luggage (kg)</label>
                        <input id="luggage" type="number" name="luggage_kg" min="0" max="200" value="0" class="input">
                        <p class="help">{{ $plan->luggage_kg_included }} kg included; @taka($plan->extra_luggage_fee_per_kg) per extra kg.</p>
                    </div>
                @endif

                <fieldset>
                    <legend class="label">Pay with</legend>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="payment_method" value="wallet" checked class="text-brand-600"> Wallet</label>
                        @if (config('rideme.booking.cash_allowed'))
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="payment_method" value="cash" class="text-brand-600"> Cash to driver</label>
                        @endif
                    </div>
                </fieldset>

                <button type="submit" class="btn btn-primary btn-lg w-full" @disabled(! $open || ! $trip->seatsLeft())>{{ $open ? ($trip->seatsLeft() ? 'Book this ride' : 'Fully booked') : 'Booking closed' }}</button>
            </form>

            @if ($planPrices)
                <div class="card" id="plans">
                    <h3 class="card-title">Travel this route regularly?</h3>
                    <p class="mt-1 text-sm text-slate-600">One payment reserves your seat on every trip in the period.</p>
                    <div class="mt-4 space-y-3">
                        @foreach ($planPrices as $period => $price)
                            <form method="POST" action="{{ route('app.plans.store') }}" class="rounded-xl border border-slate-200 p-4">
                                @csrf
                                <input type="hidden" name="route_plan_id" value="{{ $plan->id }}">
                                <input type="hidden" name="period" value="{{ $period }}">
                                <input type="hidden" name="from_stop_id" value="{{ $from->id }}">
                                <input type="hidden" name="to_stop_id" value="{{ $to->id }}">
                                <div class="flex items-center justify-between">
                                    <p class="font-semibold capitalize text-slate-900">{{ $period }} plan</p>
                                    <p class="text-lg font-semibold text-brand-700">@taka($price)</p>
                                </div>
                                <div class="mt-3 flex flex-wrap items-end gap-3">
                                    <div class="flex-1"><label class="label text-xs">Starts</label><input type="date" name="starts_on" value="{{ today()->toDateString() }}" min="{{ today()->toDateString() }}" class="input"></div>
                                    <label class="flex items-center gap-1.5 pb-2.5 text-xs text-slate-600"><input type="checkbox" name="auto_renew" value="1" class="rounded border-slate-300 text-brand-600"> Auto-renew</label>
                                    <button type="submit" class="btn btn-outline">Subscribe</button>
                                </div>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
