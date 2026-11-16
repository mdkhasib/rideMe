@extends('layouts.app')
@section('title', 'Route map')
@section('content')
    <div x-data="routeMap(@js($data), @js(['url' => route('app.live.map'), 'canPost' => $canPostRoutes, 'post' => route('app.routes.create')]))" class="grid gap-6 lg:grid-cols-[360px_1fr]">
        <div class="space-y-5 self-start">
            <div class="card space-y-4">
                <h2 class="card-title">What to show</h2>
                <label class="flex items-center justify-between gap-3 text-sm"><span class="flex items-center gap-2"><span class="h-3 w-6 rounded bg-brand-600"></span> Routes posted by drivers <span class="text-slate-500" x-text="'(' + routes.length + ')'"></span></span><input type="checkbox" x-model="layers.routes" @change="draw()" class="rounded border-slate-300 text-brand-600"></label>
                <label class="flex items-center justify-between gap-3 text-sm"><span class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-accent-500"></span> What passengers ask for <span class="text-slate-500" x-text="'(' + demandPeople + ' people)'"></span></span><input type="checkbox" x-model="layers.demand" @change="draw()" class="rounded border-slate-300 text-brand-600"></label>
                <label class="flex items-center justify-between gap-3 text-sm"><span class="flex items-center gap-2"><span class="h-3 w-3 rounded-full bg-sky-500"></span> Drivers online now <span class="text-slate-500" x-text="'(' + drivers.length + ')'"></span></span><input type="checkbox" x-model="layers.drivers" @change="draw()" class="rounded border-slate-300 text-brand-600"></label>
                <div>
                    <label class="label" for="purpose">Passenger requests for</label>
                    <select id="purpose" x-model="purpose" @change="draw()" class="input"><option value="all">All</option><option value="office">Office</option><option value="school">School</option><option value="university">University</option><option value="other">Other</option></select>
                </div>
                <div class="flex flex-wrap gap-3 text-xs text-slate-600">
                    <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full" style="background:#f59e0b"></span> Office</span>
                    <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full" style="background:#8b5cf6"></span> School</span>
                    <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full" style="background:#0ea5e9"></span> University</span>
                    <span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-full" style="background:#64748b"></span> Other</span>
                </div>
                <a href="{{ route('app.commute.index') }}" class="btn btn-accent w-full">Post my route request</a>
            </div>

            @if ($assignments->isNotEmpty())
                <div class="card">
                    <h2 class="card-title">RideMe asks you to serve</h2>
                    <ul class="mt-3 space-y-3 text-sm">
                        @foreach ($assignments as $assignment)
                            <li class="rounded-xl bg-amber-50 p-3">
                                <p class="font-semibold text-slate-900">{{ $assignment->commuteRequest->origin_label ?: $assignment->commuteRequest->originArea->name }} → {{ $assignment->commuteRequest->destination_label ?: $assignment->commuteRequest->destinationArea->name }}</p>
                                <p class="text-xs text-slate-600">{{ ucfirst($assignment->commuteRequest->purpose) }} · arrive by {{ substr($assignment->commuteRequest->arrive_by, 0, 5) }}{{ $assignment->note ? ' · '.$assignment->note : '' }}</p>
                                <a href="{{ route('app.routes.create', ['assignment' => $assignment->id]) }}" class="mt-2 inline-block text-sm font-semibold text-brand-700">Post this route</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card" x-show="layers.demand" x-cloak>
                <h2 class="card-title">Busiest passenger requests</h2>
                <ul class="mt-3 divide-y divide-slate-100 text-sm">
                    <template x-for="(item, index) in visibleDemand().slice(0, 6)" :key="index">
                        <li><button type="button" class="flex w-full items-center justify-between gap-3 py-2.5 text-left" @click="focusDemand(item)"><span><span class="font-medium text-slate-900" x-text="item.origin.name + ' → ' + item.destination.name"></span><span class="block text-xs capitalize text-slate-500" x-text="item.purpose + ' · arrive by ' + item.arrive_by"></span></span><span class="badge badge-amber" x-text="item.people + ' people'"></span></button></li>
                    </template>
                    <li x-show="!visibleDemand().length" class="py-2.5 text-slate-500">No requests yet.</li>
                </ul>
            </div>
        </div>
        <div x-ref="map" class="h-[65vh] min-h-[460px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 lg:h-[calc(100vh-9rem)]"></div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('routeMap', (initial, config) => ({
                routes: initial.routes, demand: initial.demand, drivers: initial.drivers, map: null,
                layers: { routes: true, demand: true, drivers: true }, purpose: 'all',
                colors: { office: '#f59e0b', school: '#8b5cf6', university: '#0ea5e9', other: '#64748b' },
                days: ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],

                get demandPeople() { return this.demand.reduce((total, item) => total + item.people, 0); },
                visibleDemand() { return this.demand.filter((item) => this.purpose === 'all' || item.purpose === this.purpose); },

                async init() {
                    this.map = await RideMap.create(this.$refs.map);
                    this.draw(true);
                    setInterval(() => rmHttp(config.url).then((r) => { this.routes = r.data.routes; this.demand = r.data.demand; this.drivers = r.data.drivers; this.draw(); }).catch(() => {}), 15000);
                },
                dayText(days) { return days.map((d) => this.days[d]).join(', '); },
                draw(fit) {
                    ['routes', 'demand', 'drivers'].forEach((group) => this.map.clearGroup(group));
                    const bounds = [];
                    if (this.layers.routes) {
                        this.routes.forEach((route) => {
                            const path = route.stops.map((s) => [s.lat, s.lng]);
                            const popup = '<b>' + RideMap.escape(route.title) + '</b><br>Leaves ' + route.time + ' · ' + this.dayText(route.days) + '<br>' + RideMap.taka(route.fare) + ' a seat · ' + route.seats + ' seats · driver ' + RideMap.escape(route.driver);
                            this.map.line(path, { color: route.service_type === 'commute' ? '#059669' : '#2563eb', weight: 5, popup, group: 'routes' });
                            route.stops.forEach((s, i) => this.map.marker({ lat: s.lat, lng: s.lng, radius: i === 0 || i === route.stops.length - 1 ? 8 : 5, color: '#047857', title: s.name, popup, group: 'routes' }));
                            if (route.service_type !== 'intercity') { path.forEach((p) => bounds.push(p)); }
                        });
                    }
                    if (this.layers.demand) {
                        this.visibleDemand().forEach((item) => {
                            const color = this.colors[item.purpose] || '#64748b', from = [item.origin.lat, item.origin.lng], to = [item.destination.lat, item.destination.lng];
                            let popup = '<b>' + item.people + (item.people === 1 ? ' person' : ' people') + ' · ' + RideMap.escape(item.purpose) + '</b><br>' + RideMap.escape(item.origin.name) + ' → ' + RideMap.escape(item.destination.name) + '<br>Arrive by ' + item.arrive_by + ' · ' + this.dayText(item.days) + (item.average_max_fare ? '<br>Will pay about ' + RideMap.taka(item.average_max_fare) : '');
                            if (config.canPost) {
                                const query = new URLSearchParams({ from_lat: item.origin.lat, from_lng: item.origin.lng, to_lat: item.destination.lat, to_lng: item.destination.lng, arrive_by: item.arrive_by, days: item.days.join(',') });
                                popup += '<br><a href="' + config.post + '?' + query + '" style="font-weight:700;color:#047857">Post a route for this</a>';
                            }
                            this.map.line([from, to], { color, dashed: true, weight: 3, popup, group: 'demand' });
                            this.map.marker({ lat: from[0], lng: from[1], label: String(item.people), color, radius: 10 + Math.min(item.people * 2, 12), popup, group: 'demand' });
                            this.map.marker({ lat: to[0], lng: to[1], color: '#0f172a', radius: 6, title: item.destination.name, popup, group: 'demand' });
                            bounds.push(from, to);
                        });
                    }
                    if (this.layers.drivers) {
                        this.drivers.forEach((d) => this.map.marker({ lat: d.lat, lng: d.lng, radius: 7, color: d.category === 'bike' ? '#f59e0b' : '#2563eb', title: (d.category || 'driver') + (d.busy ? ' (busy)' : ''), group: 'drivers' }));
                    }
                    if (fit && bounds.length) { this.map.fit(bounds, 50); }
                },
                focusDemand(item) {
                    this.map.fit([[item.origin.lat, item.origin.lng], [item.destination.lat, item.destination.lng]], 90);
                },
            }));
        });
    </script>
@endpush
