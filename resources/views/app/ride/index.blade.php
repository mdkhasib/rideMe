@extends('layouts.app')
@section('title', 'Book a ride')
@section('content')
    @php
        $config = [
            'points' => $points,
            'categories' => $categories->map(fn ($pricing) => ['id' => $pricing->vehicle_category_id, 'slug' => $pricing->category->slug, 'name' => $pricing->category->name]),
            'estimateUrl' => route('app.live.estimate'),
            'mapUrl' => route('app.live.map'),
            'balance' => $balance,
        ];
    @endphp
    <div x-data="rideBooking(@js($config))" class="grid gap-6 lg:grid-cols-[400px_1fr]">
        <form method="POST" action="{{ route('app.ride.store') }}" class="card space-y-5 self-start">
            @csrf
            <input type="hidden" name="pickup_lat" :value="pickup?.lat"><input type="hidden" name="pickup_lng" :value="pickup?.lng"><input type="hidden" name="pickup_label" :value="pickup?.label">
            <input type="hidden" name="dropoff_lat" :value="dropoff?.lat"><input type="hidden" name="dropoff_lng" :value="dropoff?.lng"><input type="hidden" name="dropoff_label" :value="dropoff?.label">
            <input type="hidden" name="vehicle_category_id" :value="category">

            <div>
                <h2 class="card-title">Where to?</h2>
                <p class="text-sm text-slate-600">Tap the map to place your pickup (A) and drop-off (B), or choose a known place. Drag a pin to adjust.</p>
            </div>

            <div class="space-y-3">
                <button type="button" @click="target = 'pickup'" :class="target === 'pickup' ? 'border-brand-600 ring-2 ring-brand-500/20' : 'border-slate-300'" class="flex w-full items-center gap-3 rounded-xl border bg-white p-3 text-left">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">A</span>
                    <span class="min-w-0"><span class="block text-xs text-slate-500">Pickup</span><span class="block truncate text-sm font-medium text-slate-900" x-text="pickup ? pickup.label : 'Tap the map or choose below'"></span></span>
                </button>
                <button type="button" @click="target = 'dropoff'" :class="target === 'dropoff' ? 'border-brand-600 ring-2 ring-brand-500/20' : 'border-slate-300'" class="flex w-full items-center gap-3 rounded-xl border bg-white p-3 text-left">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-bold text-white">B</span>
                    <span class="min-w-0"><span class="block text-xs text-slate-500">Drop-off</span><span class="block truncate text-sm font-medium text-slate-900" x-text="dropoff ? dropoff.label : 'Tap the map or choose below'"></span></span>
                </button>
                <div class="flex gap-2">
                    <select class="input" @change="choose($event.target.value); $event.target.value = ''" aria-label="Known places">
                        <option value="">Choose a known place…</option>
                        <template x-for="point in points" :key="point.id"><option :value="point.id" x-text="point.name"></option></template>
                    </select>
                    <button type="button" class="btn btn-outline" @click="locate()" title="Use my location"><x-svg name="pin" class="h-4 w-4" /></button>
                </div>
            </div>

            <div x-show="quotes.length" x-cloak class="space-y-2">
                <p class="label mb-0">Choose a ride <span class="font-normal text-slate-500" x-text="quotes[0] ? '· ' + quotes[0].distance_km + ' km' : ''"></span></p>
                <template x-for="quote in quotes" :key="quote.vehicle_category_id">
                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border p-3 transition" :class="category == quote.vehicle_category_id ? 'border-brand-600 bg-brand-50' : 'border-slate-300 hover:border-slate-400'">
                        <span class="flex items-center gap-3">
                            <input type="radio" class="sr-only" :value="quote.vehicle_category_id" x-model="category">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-brand-700 shadow-sm"><x-svg name="car" class="h-6 w-6" x-show="quote.category !== 'bike'" /><x-svg name="bike" class="h-6 w-6" x-show="quote.category === 'bike'" /></span>
                            <span><span class="block font-semibold text-slate-900" x-text="quote.name"></span><span class="block text-xs text-slate-500" x-text="quote.surge_multiplier > 1 ? 'High demand · ×' + quote.surge_multiplier : 'Upfront fare, no surprises'"></span></span>
                        </span>
                        <span class="text-lg font-semibold text-slate-900" x-text="RideMap.taka(quote.fare)"></span>
                    </label>
                </template>
            </div>
            <p x-show="error" x-cloak class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error"></p>

            <fieldset x-show="quotes.length" x-cloak>
                <legend class="label">Pay with</legend>
                <div class="grid grid-cols-2 gap-3">
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="payment_method" value="wallet" x-model="payment" class="text-brand-600"> Wallet <span class="text-xs text-slate-500" x-text="RideMap.taka(balance)"></span></label>
                    @if ($cashAllowed)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50"><input type="radio" name="payment_method" value="cash" x-model="payment" class="text-brand-600"> Cash</label>
                    @endif
                </div>
                <p class="error" x-show="payment === 'wallet' && selected && balance < selected.fare" x-cloak>Your wallet is short. <a href="{{ route('app.wallet') }}" class="underline">Add money</a> or pay cash.</p>
            </fieldset>

            <button type="submit" class="btn btn-primary btn-lg w-full" :disabled="!selected || (payment === 'wallet' && balance < selected.fare)">
                <x-svg name="bolt" class="h-5 w-5" /> <span x-text="selected ? 'Book ' + selected.name + ' · ' + RideMap.taka(selected.fare) : 'Book a ride'"></span>
            </button>
            <p class="text-center text-xs text-slate-500" x-text="nearby"></p>
        </form>

        <div class="relative">
            <div x-ref="map" class="h-[60vh] min-h-[420px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 lg:h-[calc(100vh-9rem)]"></div>
            <p class="pointer-events-none absolute left-3 top-3 z-[500] rounded-full bg-white/95 px-3 py-1 text-xs font-semibold text-slate-700 shadow" x-text="target === 'pickup' ? 'Tap to set pickup (A)' : 'Tap to set drop-off (B)'"></p>
        </div>
    </div>

    <p class="mt-6 text-sm text-slate-600">Rather ride at the same time every day? <a href="{{ route('app.commute.index') }}" class="font-semibold text-brand-700">Post a route request</a> and drivers will build a fixed route for you.</p>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('rideBooking', (config) => ({
                points: config.points, categories: config.categories, balance: config.balance,
                pickup: null, dropoff: null, target: 'pickup', quotes: [], category: null, payment: 'wallet',
                error: '', nearby: '', map: null, pins: {}, drivers: [],

                get selected() { return this.quotes.find((quote) => quote.vehicle_category_id == this.category) || null; },

                async init() {
                    this.map = await RideMap.create(this.$refs.map);
                    this.map.onClick((lat, lng) => this.place(this.target, lat, lng));
                    this.refreshDrivers();
                    setInterval(() => this.refreshDrivers(), 10000);
                    this.locate(true);
                },
                inCountry(lat, lng) { return lat > 20.5 && lat < 26.7 && lng > 88 && lng < 92.8; },
                nearestName(lat, lng) {
                    let best = null, bestKm = Infinity;
                    this.points.forEach((point) => { const km = RideMap.km([lat, lng], [point.lat, point.lng]); if (km < bestKm) { best = point; bestKm = km; } });
                    return best && bestKm < 3 ? 'Near ' + best.name : 'Pinned location';
                },
                choose(id) {
                    const point = this.points.find((p) => p.id == id);
                    if (point) { this.place(this.target, point.lat, point.lng, point.name); }
                },
                locate(quiet) {
                    RideMap.locate().then(([lat, lng]) => {
                        if (this.inCountry(lat, lng)) { this.place('pickup', lat, lng, 'My location'); } else if (!quiet) { this.error = 'Your location is outside Bangladesh. Tap the map instead.'; }
                    }).catch((e) => { if (!quiet) { this.error = e.message; } });
                },
                place(kind, lat, lng, label) {
                    lat = Number(lat.toFixed(6)); lng = Number(lng.toFixed(6));
                    this[kind] = { lat, lng, label: label || this.nearestName(lat, lng) };
                    if (this.pins[kind]) { this.pins[kind].remove(); }
                    this.pins[kind] = this.map.marker({
                        lat, lng, label: kind === 'pickup' ? 'A' : 'B', color: kind === 'pickup' ? '#059669' : '#0f172a', radius: 13, draggable: true, z: 1000,
                        onDragEnd: (newLat, newLng) => this.place(kind, newLat, newLng),
                    });
                    if (kind === 'pickup' && !this.dropoff) { this.target = 'dropoff'; }
                    this.map.clearGroup('link');
                    if (this.pickup && this.dropoff) {
                        this.map.line([[this.pickup.lat, this.pickup.lng], [this.dropoff.lat, this.dropoff.lng]], { dashed: true, color: '#0f172a', group: 'link' });
                        this.map.fit([[this.pickup.lat, this.pickup.lng], [this.dropoff.lat, this.dropoff.lng]], 60);
                        this.estimate();
                    } else { this.map.setView(lat, lng, 15); }
                    this.countNearby();
                },
                estimate() {
                    this.error = '';
                    rmHttp(config.estimateUrl, 'POST', { pickup_lat: this.pickup.lat, pickup_lng: this.pickup.lng, dropoff_lat: this.dropoff.lat, dropoff_lng: this.dropoff.lng })
                        .then((response) => { this.quotes = response.data; if (!this.selected && this.quotes.length) { this.category = this.quotes[0].vehicle_category_id; } })
                        .catch((e) => { this.quotes = []; this.category = null; this.error = e.message; });
                },
                refreshDrivers() {
                    rmHttp(config.mapUrl).then((response) => {
                        this.drivers = response.data.drivers;
                        this.map.clearGroup('drivers');
                        this.drivers.forEach((d) => this.map.marker({ lat: d.lat, lng: d.lng, radius: 7, color: d.category === 'bike' ? '#f59e0b' : '#2563eb', title: d.category, group: 'drivers' }));
                        this.countNearby();
                    }).catch(() => {});
                },
                countNearby() {
                    const origin = this.pickup ? [this.pickup.lat, this.pickup.lng] : null;
                    const near = this.drivers.filter((d) => !d.busy && (!origin || RideMap.km(origin, [d.lat, d.lng]) <= 5));
                    const bikes = near.filter((d) => d.category === 'bike').length, cars = near.filter((d) => d.category === 'car').length;
                    this.nearby = near.length ? bikes + ' bike' + (bikes === 1 ? '' : 's') + ' and ' + cars + ' car' + (cars === 1 ? '' : 's') + ' nearby' : 'No drivers online nearby right now';
                },
            }));
        });
    </script>
@endpush
