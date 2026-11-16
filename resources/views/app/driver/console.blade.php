@extends('layouts.app')
@section('title', 'Driver console')
@section('content')
    @if (! $approved)
        <div class="card text-center">
            <p class="font-semibold text-slate-900">Verify your driver account to take rides</p>
            <a href="{{ route('app.verification') }}" class="btn btn-primary btn-sm mt-4">Open verification</a>
        </div>
    @elseif ($vehicles->isEmpty())
        <div class="card text-center">
            <p class="font-semibold text-slate-900">Add a verified bike or car to take on-demand rides</p>
            <a href="{{ route('app.verification') }}" class="btn btn-primary btn-sm mt-4">Add a vehicle</a>
        </div>
    @else
        @php
            $urls = [
                'state' => route('app.live.driver.state'), 'online' => route('app.live.driver.online'), 'offline' => route('app.live.driver.offline'),
                'location' => route('app.live.driver.location'), 'offer' => url('/app/live/driver/offers'), 'ride' => url('/app/live/driver/rides'),
            ];
        @endphp
        <div x-data="driverConsole(@js($state), @js($vehicles), @js($urls))" class="grid gap-6 lg:grid-cols-[420px_1fr]">
            <div class="space-y-5 self-start">
                <div class="card space-y-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2"><span class="h-3 w-3 rounded-full" :class="online ? 'bg-brand-500' : 'bg-slate-300'"></span><span class="font-semibold text-slate-900" x-text="online ? 'You are online' : 'You are offline'"></span></div>
                        <p class="text-xs text-slate-500">Today: {{ $todayRides }} {{ Str::plural('ride', $todayRides) }} · @taka($todayEarnings)</p>
                    </div>
                    <div x-show="!online" x-cloak class="space-y-3">
                        <div><label class="label" for="vehicle">Vehicle</label><select id="vehicle" x-model="vehicleId" class="input"><template x-for="v in vehicles" :key="v.id"><option :value="v.id" x-text="v.model + ' · ' + (v.plate || '')"></option></template></select></div>
                        <button type="button" class="btn btn-primary btn-lg w-full" :disabled="busy" @click="goOnline()"><x-svg name="bolt" class="h-5 w-5" /> Go online</button>
                        <p class="help">Allow location when asked. On a computer without GPS, click the map to say where you are.</p>
                    </div>
                    <button type="button" x-show="online && !ride" x-cloak class="btn btn-outline w-full" @click="goOffline()">Go offline</button>
                    <p x-show="error" x-cloak class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error"></p>
                </div>

                {{-- Offers --}}
                <template x-for="offer in offers" :key="offer.id">
                    <div class="card space-y-3 border-2 border-brand-500">
                        <div class="flex items-center justify-between"><span class="badge badge-green">New ride request</span><span class="text-sm font-semibold text-red-600" x-text="offer.seconds_left + 's'"></span></div>
                        <div class="flex items-end justify-between"><p class="text-3xl font-semibold text-slate-900" x-text="RideMap.taka(offer.earnings)"></p><p class="text-sm text-slate-500">you earn · <span x-text="offer.payment_method"></span></p></div>
                        <dl class="space-y-1 text-sm">
                            <div class="flex gap-2"><dt class="w-16 text-slate-500">Pickup</dt><dd class="font-medium text-slate-900"><span x-text="offer.pickup.label || 'Pinned location'"></span> <span class="text-slate-500" x-text="'· ' + offer.distance_to_pickup_km + ' km away'"></span></dd></div>
                            <div class="flex gap-2"><dt class="w-16 text-slate-500">Drop-off</dt><dd class="font-medium text-slate-900"><span x-text="offer.dropoff.label || 'Pinned location'"></span> <span class="text-slate-500" x-text="'· ' + offer.trip_km + ' km trip'"></span></dd></div>
                        </dl>
                        <div class="grid grid-cols-2 gap-3"><button type="button" class="btn btn-primary" @click="accept(offer)">Accept</button><button type="button" class="btn btn-outline" @click="decline(offer)">Decline</button></div>
                    </div>
                </template>
                <p x-show="online && !ride && !offers.length" x-cloak class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">Waiting for ride requests near you…</p>

                {{-- Current ride --}}
                <template x-if="ride">
                    <div class="card space-y-4">
                        <div class="flex items-center justify-between"><span class="badge badge-green" x-text="ride.status.replace('_', ' ')"></span><span class="text-lg font-semibold text-slate-900" x-text="RideMap.taka(ride.fare.estimate)"></span></div>
                        <div class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-100 font-bold text-brand-800" x-text="ride.passenger.name.charAt(0)"></span><div class="flex-1"><p class="font-semibold text-slate-900" x-text="ride.passenger.name"></p><p class="text-xs text-slate-500" x-text="'Pays by ' + ride.payment.method"></p></div><a x-show="ride.passenger.phone" :href="'tel:' + ride.passenger.phone" class="btn btn-outline btn-sm"><x-svg name="phone" class="h-4 w-4" /> Call</a></div>
                        <dl class="space-y-1 text-sm">
                            <div class="flex gap-2"><dt class="w-16 text-slate-500">Pickup</dt><dd class="font-medium text-slate-900" x-text="ride.pickup.label || 'Pinned location'"></dd></div>
                            <div class="flex gap-2"><dt class="w-16 text-slate-500">Drop-off</dt><dd class="font-medium text-slate-900" x-text="ride.dropoff.label || 'Pinned location'"></dd></div>
                        </dl>
                        <a :href="navigateUrl()" target="_blank" rel="noopener" class="btn btn-outline w-full"><x-svg name="map" class="h-4 w-4" /> Navigate in Google Maps</a>
                        <button type="button" x-show="ride.status === 'accepted'" class="btn btn-primary w-full" @click="act('arrive')">I have arrived at the pickup</button>
                        <div x-show="ride.status === 'arrived'" class="flex gap-2"><input x-model="code" inputmode="numeric" maxlength="4" placeholder="Passenger’s code" class="input text-center font-mono text-lg tracking-widest"><button type="button" class="btn btn-primary" @click="act('start', { code })">Start ride</button></div>
                        <button type="button" x-show="ride.status === 'in_progress'" class="btn btn-primary btn-lg w-full" @click="act('complete')" x-text="'Complete ride' + (ride.payment.method === 'cash' ? ' · collect ' + RideMap.taka(ride.fare.estimate) : '')"></button>
                        <div x-show="['accepted', 'arrived'].includes(ride.status)" class="flex gap-2"><input x-model="reason" placeholder="Reason to cancel" class="input"><button type="button" class="btn btn-ghost text-red-600" @click="act('cancel', { reason })">Cancel</button></div>
                    </div>
                </template>

                @if ($recent->isNotEmpty())
                    <div class="card">
                        <h2 class="card-title">Recent rides</h2>
                        <ul class="mt-3 divide-y divide-slate-100 text-sm">
                            @foreach ($recent as $past)
                                <li class="flex items-center justify-between gap-3 py-2.5"><span><span class="font-medium text-slate-900">{{ $past->pickup_label ?: 'Pinned location' }} → {{ $past->dropoff_label ?: 'Pinned location' }}</span><span class="block text-xs text-slate-500">{{ $past->created_at->format('D j M, g:i A') }} · {{ $past->category->name }}</span></span><span class="text-right">@taka($past->fare_final ?? $past->fare_estimate)<span class="block"><x-status :value="$past->status" /></span></span></li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            <div class="relative">
                <div x-ref="map" class="h-[60vh] min-h-[420px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 lg:h-[calc(100vh-9rem)]"></div>
                <p class="pointer-events-none absolute left-3 top-3 z-[500] rounded-full bg-white/95 px-3 py-1 text-xs font-semibold text-slate-700 shadow" x-text="manual ? 'Click the map to move yourself' : 'Using your device location'"></p>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('driverConsole', (initial, vehicles, urls) => ({
                vehicles, vehicleId: vehicles[0] ? vehicles[0].id : null,
                online: initial.online, offers: initial.offers, ride: initial.ride, position: initial.location ? [initial.location.lat, initial.location.lng] : null,
                manual: false, busy: false, error: '', code: '', reason: '', map: null, me: null, watcher: null, loop: null,

                async init() {
                    this.map = await RideMap.create(this.$refs.map);
                    this.map.onClick((lat, lng) => { if (!this.online || this.manual || !navigator.geolocation) { this.manual = true; this.setPosition(lat, lng); } });
                    if (this.position) { this.map.setView(this.position[0], this.position[1], 14); }
                    this.draw();
                    if (this.online) { this.startLoop(); }
                    setInterval(() => { this.offers.forEach((o) => { o.seconds_left = Math.max(0, o.seconds_left - 1); }); this.offers = this.offers.filter((o) => o.seconds_left > 0); }, 1000);
                },
                setPosition(lat, lng) { this.position = [Number(lat.toFixed(6)), Number(lng.toFixed(6))]; this.drawMe(); if (this.online) { this.report(); } },
                drawMe() {
                    if (this.me) { this.me.remove(); }
                    if (this.position) { this.me = this.map.marker({ lat: this.position[0], lng: this.position[1], label: 'You', color: '#2563eb', radius: 15, z: 3000, draggable: true, onDragEnd: (lat, lng) => { this.manual = true; this.setPosition(lat, lng); } }); }
                },
                draw() {
                    this.drawMe();
                    this.map.clearGroup('ride');
                    const points = this.position ? [this.position] : [];
                    const show = (spot, label, color, text) => { this.map.marker({ lat: spot.lat, lng: spot.lng, label, color, radius: 13, popup: text, group: 'ride' }); points.push([spot.lat, spot.lng]); };
                    this.offers.forEach((offer) => show(offer.pickup, '▶', '#059669', 'Pickup: ' + RideMap.escape(offer.pickup.label || 'pinned location')));
                    if (this.ride) {
                        show(this.ride.pickup, 'A', '#059669', 'Pickup');
                        show(this.ride.dropoff, 'B', '#0f172a', 'Drop-off');
                    }
                    if (points.length > 1) { this.map.fit(points, 70); }
                },
                apply(state) {
                    const changed = JSON.stringify([state.offers.map((o) => o.id), state.ride && state.ride.status]) !== JSON.stringify([this.offers.map((o) => o.id), this.ride && this.ride.status]);
                    this.online = state.online; this.offers = state.offers; this.ride = state.ride;
                    if (!this.online) { this.stopLoop(); }
                    if (changed) { this.draw(); }
                },
                locate() {
                    return RideMap.locate().then((p) => { this.manual = false; this.position = p; this.drawMe(); }).catch(() => { this.manual = true; });
                },
                async goOnline() {
                    this.error = ''; this.busy = true;
                    if (!this.position) { await this.locate(); }
                    if (!this.position) { this.busy = false; this.error = 'Allow location, or click the map once to say where you are, then press Go online again.'; return; }
                    rmHttp(urls.online, 'POST', { vehicle_id: this.vehicleId, lat: this.position[0], lng: this.position[1] })
                        .then((r) => { this.apply(r.data); this.startLoop(); }).catch((e) => { this.error = e.message; }).finally(() => { this.busy = false; });
                },
                goOffline() { rmHttp(urls.offline, 'POST').then((r) => this.apply(r.data)).catch((e) => { this.error = e.message; }); },
                startLoop() { this.stopLoop(); this.loop = setInterval(() => this.report(), 5000); this.report(); },
                stopLoop() { if (this.loop) { clearInterval(this.loop); this.loop = null; } },
                async report() {
                    if (!this.manual) { await this.locate(); }
                    if (!this.position) { return; }
                    rmHttp(urls.location, 'POST', { lat: this.position[0], lng: this.position[1] }).then((r) => this.apply(r.data)).catch((e) => { this.error = e.message; });
                },
                accept(offer) { this.error = ''; rmHttp(urls.offer + '/' + offer.id + '/accept', 'POST').then(() => this.report()).catch((e) => { this.error = e.message; this.report(); }); },
                decline(offer) { rmHttp(urls.offer + '/' + offer.id + '/decline', 'POST').then((r) => this.apply(r.data)).catch((e) => { this.error = e.message; }); },
                act(action, body) {
                    this.error = '';
                    rmHttp(urls.ride + '/' + this.ride.id + '/' + action, 'POST', body).then(() => { this.code = ''; this.reason = ''; this.report(); }).catch((e) => { this.error = e.message; });
                },
                navigateUrl() {
                    if (!this.ride) { return '#'; }
                    const to = this.ride.status === 'in_progress' ? this.ride.dropoff : this.ride.pickup;
                    return 'https://www.google.com/maps/dir/?api=1&destination=' + to.lat + ',' + to.lng + '&travelmode=driving';
                },
            }));
        });
    </script>
@endpush
