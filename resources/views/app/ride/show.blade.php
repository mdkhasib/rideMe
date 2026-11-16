@extends('layouts.app')
@section('title', 'Your ride')
@section('content')
    <div x-data="rideTracker(@js($ride), @js(['status' => route('app.live.rides.show', $ride['id']), 'cancel' => route('app.live.rides.cancel', $ride['id']), 'rate' => route('app.live.rides.rate', $ride['id']), 'book' => route('app.ride')]))" class="grid gap-6 lg:grid-cols-[400px_1fr]">
        <div class="space-y-5 self-start">
            <div class="card space-y-4">
                <div class="flex items-center justify-between">
                    <span class="badge" :class="badge" x-text="label"></span>
                    <span class="text-sm text-slate-500" x-text="ride.category === 'bike' ? 'Bike' : 'Car'"></span>
                </div>

                <template x-if="ride.status === 'searching'">
                    <div class="text-center">
                        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-brand-50"><span class="h-8 w-8 animate-ping rounded-full bg-brand-500/60"></span></div>
                        <p class="mt-3 font-semibold text-slate-900">Finding your driver…</p>
                        <p class="text-sm text-slate-600">Nearby drivers have been asked. This takes about <span x-text="Math.max(0, secondsLeft)"></span> seconds at most.</p>
                    </div>
                </template>

                <template x-if="ride.driver && ['accepted', 'arrived', 'in_progress', 'completed'].includes(ride.status)">
                    <div class="flex items-center gap-3 rounded-2xl bg-slate-50 p-4">
                        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-brand-100 text-lg font-bold text-brand-800" x-text="ride.driver.name.charAt(0)"></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-slate-900" x-text="ride.driver.name"></p>
                            <p class="truncate text-sm text-slate-600" x-text="ride.driver.vehicle ? ride.driver.vehicle.model + ' · ' + ride.driver.vehicle.plate : ''"></p>
                            <p class="text-xs text-slate-500"><span x-text="ride.driver.rating ? '★ ' + ride.driver.rating.toFixed(1) : 'New driver'"></span></p>
                        </div>
                        <a x-show="ride.driver.phone" :href="'tel:' + ride.driver.phone" class="btn btn-outline btn-sm"><x-svg name="phone" class="h-4 w-4" /> Call</a>
                    </div>
                </template>

                <template x-if="ride.start_code">
                    <div class="rounded-2xl bg-brand-50 p-5 text-center">
                        <p class="text-xs font-semibold uppercase tracking-wide text-brand-700">Your start code</p>
                        <p class="mt-1 font-mono text-4xl font-bold tracking-[0.3em] text-brand-800" x-text="ride.start_code"></p>
                        <p class="mt-1 text-xs text-slate-500">Tell the driver this code when you get in.</p>
                    </div>
                </template>

                <p x-show="ride.status === 'accepted'" x-cloak class="text-sm text-slate-600">Your driver is on the way to <strong x-text="ride.pickup.label"></strong>.</p>
                <p x-show="ride.status === 'arrived'" x-cloak class="text-sm font-semibold text-brand-700">Your driver is waiting at the pickup point.</p>
                <p x-show="ride.status === 'in_progress'" x-cloak class="text-sm text-slate-600">Enjoy your ride to <strong x-text="ride.dropoff.label"></strong>.</p>
                <p x-show="ride.status === 'no_driver'" x-cloak class="text-sm text-slate-600">No driver was free nearby, and any payment was refunded. Please try again in a few minutes.</p>
                <p x-show="ride.status === 'cancelled'" x-cloak class="text-sm text-slate-600"><span x-text="ride.cancellation?.by === 'admin' ? 'RideMe cancelled this ride.' : 'This ride was cancelled.'"></span> <span x-show="ride.cancellation?.fee" x-text="'A cancellation fee of ' + RideMap.taka(ride.cancellation?.fee) + ' was charged.'"></span></p>

                <dl class="space-y-2 border-t border-slate-100 pt-4 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">From</dt><dd class="text-right font-medium text-slate-900" x-text="ride.pickup.label || 'Pinned location'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">To</dt><dd class="text-right font-medium text-slate-900" x-text="ride.dropoff.label || 'Pinned location'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Distance</dt><dd class="font-medium text-slate-900" x-text="ride.distance_km + ' km'"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Fare</dt><dd class="text-lg font-semibold text-slate-900" x-text="RideMap.taka(ride.fare.final || ride.fare.estimate)"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Payment</dt><dd class="font-medium capitalize text-slate-900" x-text="ride.payment.method + ' · ' + ride.payment.status"></dd></div>
                </dl>

                <p x-show="error" x-cloak class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error"></p>

                <button type="button" x-show="['searching', 'accepted', 'arrived'].includes(ride.status)" x-cloak @click="cancel()" class="btn btn-outline w-full text-red-600">Cancel ride</button>
                <a x-show="['completed', 'cancelled', 'no_driver'].includes(ride.status)" x-cloak href="{{ route('app.ride') }}" class="btn btn-primary w-full">Book another ride</a>
            </div>

            <div class="card space-y-3" x-show="ride.status === 'completed' && !rated" x-cloak>
                <h2 class="card-title">Rate your driver</h2>
                <div class="flex gap-1"><template x-for="n in 5" :key="n"><button type="button" @click="stars = n" :aria-label="n + ' stars'"><x-svg name="star" class="h-8 w-8" ::class="stars >= n ? 'fill-accent-400 text-accent-400' : 'text-slate-300'" /></button></template></div>
                <textarea x-model="comment" rows="2" class="input" placeholder="Anything to add? (optional)"></textarea>
                <button type="button" class="btn btn-primary" @click="rate()">Send rating</button>
            </div>
            <p x-show="rated" x-cloak class="rounded-xl bg-brand-50 px-4 py-3 text-sm font-medium text-brand-800">Thanks for rating your driver.</p>
        </div>

        <div x-ref="map" class="h-[60vh] min-h-[420px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 lg:h-[calc(100vh-9rem)]"></div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('rideTracker', (initial, urls) => ({
                ride: initial, error: '', map: null, driverPin: null, stars: 5, comment: '', rated: false, timer: null, now: Date.now(),
                labels: { searching: 'Searching', accepted: 'Driver on the way', arrived: 'Driver arrived', in_progress: 'On the way to you', completed: 'Completed', cancelled: 'Cancelled', no_driver: 'No driver found' },

                get label() { return this.labels[this.ride.status] || this.ride.status; },
                get badge() { return { completed: 'badge-green', in_progress: 'badge-green', accepted: 'badge-green', arrived: 'badge-green', searching: 'badge-amber', cancelled: 'badge-red', no_driver: 'badge-red' }[this.ride.status]; },
                get secondsLeft() { return this.ride.search_expires_at ? Math.round((new Date(this.ride.search_expires_at).getTime() - this.now) / 1000) : 0; },
                get open() { return ['searching', 'accepted', 'arrived', 'in_progress'].includes(this.ride.status); },

                async init() {
                    this.map = await RideMap.create(this.$refs.map);
                    this.draw();
                    this.timer = setInterval(() => { this.now = Date.now(); }, 1000);
                    const poll = () => { if (this.open) { this.refresh().finally(() => setTimeout(poll, 4000)); } };
                    setTimeout(poll, 4000);
                },
                draw() {
                    const a = [this.ride.pickup.lat, this.ride.pickup.lng], b = [this.ride.dropoff.lat, this.ride.dropoff.lng];
                    this.map.clearGroup('ride');
                    this.map.marker({ lat: a[0], lng: a[1], label: 'A', color: '#059669', radius: 13, popup: 'Pickup', group: 'ride' });
                    this.map.marker({ lat: b[0], lng: b[1], label: 'B', color: '#0f172a', radius: 13, popup: 'Drop-off', group: 'ride' });
                    this.map.line([a, b], { dashed: true, color: '#0f172a', group: 'ride' });
                    const points = [a, b], d = this.ride.driver && this.ride.driver.location;
                    if (d) {
                        points.push([d.lat, d.lng]);
                        this.map.marker({ lat: d.lat, lng: d.lng, label: this.ride.category === 'bike' ? 'B' : 'C', color: '#2563eb', radius: 12, popup: 'Your driver', group: 'ride', z: 2000 });
                    }
                    this.map.fit(points, 60);
                },
                refresh() {
                    return rmHttp(urls.status).then((response) => {
                        const before = this.ride.status, hadDriver = !!(this.ride.driver && this.ride.driver.location);
                        this.ride = response.data;
                        if (before !== this.ride.status || hadDriver || this.ride.driver) { this.draw(); }
                    }).catch(() => {});
                },
                cancel() {
                    const fee = this.ride.status === 'arrived' ? ' A cancellation fee applies now that your driver has arrived.' : '';
                    if (!confirm('Cancel this ride?' + fee)) { return; }
                    this.error = '';
                    rmHttp(urls.cancel, 'POST').then((response) => { this.ride = response.data; this.draw(); }).catch((e) => { this.error = e.message; });
                },
                rate() {
                    rmHttp(urls.rate, 'POST', { stars: this.stars, comment: this.comment || null }).then(() => { this.rated = true; }).catch((e) => { this.error = e.message; });
                },
            }));
        });
    </script>
@endpush
