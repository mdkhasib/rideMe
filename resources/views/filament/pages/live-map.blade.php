<x-filament-panels::page>
    <script>window.RIDEME = { googleKey: @json($googleKey) };</script>
    <script src="{{ asset('js/rideme-map.js') }}"></script>

    <div x-data="adminLiveMap(@js($data), @js(['url' => $dataUrl, 'commuteUrl' => $commuteUrl]))" style="display: grid; gap: 16px">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px">
            @foreach ($stats as $label => $value)
                <x-filament::section compact>
                    <div style="font-size: 12px; opacity: .7">{{ $label }}</div>
                    <div style="font-size: 26px; font-weight: 600; line-height: 1.2">{{ $value }}</div>
                </x-filament::section>
            @endforeach
        </div>

        <x-filament::section compact>
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px 24px; font-size: 14px">
                <label style="display: flex; align-items: center; gap: 6px"><input type="checkbox" x-model="layers.routes" @change="draw()"> Driver routes <span style="opacity: .6" x-text="'(' + routes.length + ')'"></span></label>
                <label style="display: flex; align-items: center; gap: 6px"><input type="checkbox" x-model="layers.demand" @change="draw()"> Passenger requests <span style="opacity: .6" x-text="'(' + demand.length + ' groups)'"></span></label>
                <label style="display: flex; align-items: center; gap: 6px"><input type="checkbox" x-model="layers.drivers" @change="draw()"> Drivers online <span style="opacity: .6" x-text="'(' + drivers.length + ')'"></span></label>
                <label style="display: flex; align-items: center; gap: 6px"><input type="checkbox" x-model="layers.rides" @change="draw()"> Live rides <span style="opacity: .6" x-text="'(' + rides.length + ')'"></span></label>
                <span style="margin-left: auto; font-size: 12px; opacity: .6" x-text="'Updated ' + updated"></span>
            </div>
        </x-filament::section>

        <div wire:ignore x-ref="map" style="height: 70vh; min-height: 480px; width: 100%; border-radius: 12px; overflow: hidden; background: #e5e7eb"></div>
        <p style="font-size: 12px; opacity: .7">To hand a passenger request to a driver, open <a class="underline" :href="config.commuteUrl">Route requests</a> and use “Assign to driver”. To move a waiting ride, open Ride requests and use “Assign driver”.</p>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('adminLiveMap', (initial, config) => ({
                config, routes: initial.routes, demand: initial.demand, drivers: initial.drivers, rides: initial.rides, map: null, updated: 'just now',
                layers: { routes: true, demand: true, drivers: true, rides: true },
                colors: { office: '#f59e0b', school: '#8b5cf6', university: '#0ea5e9', other: '#64748b' },
                async init() {
                    this.map = await RideMap.create(this.$refs.map);
                    this.draw(true);
                    setInterval(() => rmHttp(config.url).then((data) => { Object.assign(this, { routes: data.routes, demand: data.demand, drivers: data.drivers, rides: data.rides }); this.updated = new Date().toLocaleTimeString(); this.draw(); }).catch(() => {}), 10000);
                },
                draw(fit) {
                    ['routes', 'demand', 'drivers', 'rides'].forEach((group) => this.map.clearGroup(group));
                    const bounds = [], esc = RideMap.escape;
                    if (this.layers.routes) {
                        this.routes.forEach((route) => {
                            const path = route.stops.map((s) => [s.lat, s.lng]);
                            const popup = '<b>' + esc(route.title) + '</b><br>Leaves ' + route.time + ' · ' + RideMap.taka(route.fare) + ' a seat · ' + route.seats + ' seats<br>Driver ' + esc(route.driver) + ' · ' + esc(route.category);
                            this.map.line(path, { color: '#059669', weight: 4, popup, group: 'routes' });
                            path.forEach((p, i) => this.map.marker({ lat: p[0], lng: p[1], radius: i === 0 || i === path.length - 1 ? 7 : 4, color: '#047857', title: route.stops[i].name, popup, group: 'routes' }));
                            if (route.service_type !== 'intercity') { path.forEach((p) => bounds.push(p)); }
                        });
                    }
                    if (this.layers.demand) {
                        this.demand.forEach((item) => {
                            const color = this.colors[item.purpose] || '#64748b', from = [item.origin.lat, item.origin.lng], to = [item.destination.lat, item.destination.lng];
                            const popup = '<b>' + item.people + ' people · ' + esc(item.purpose) + '</b><br>' + esc(item.origin.name) + ' → ' + esc(item.destination.name) + '<br>Arrive by ' + item.arrive_by + '<br>Requests #' + item.request_ids.join(', #') + '<br><a href="' + this.config.commuteUrl + '" style="font-weight:700">Open route requests</a>';
                            this.map.line([from, to], { color, dashed: true, weight: 3, popup, group: 'demand' });
                            this.map.marker({ lat: from[0], lng: from[1], label: String(item.people), color, radius: 10 + Math.min(item.people * 2, 12), popup, group: 'demand' });
                            this.map.marker({ lat: to[0], lng: to[1], color: '#0f172a', radius: 6, popup, group: 'demand' });
                            bounds.push(from, to);
                        });
                    }
                    if (this.layers.drivers) {
                        this.drivers.forEach((d) => this.map.marker({ lat: d.lat, lng: d.lng, radius: 9, label: d.category === 'bike' ? 'B' : 'C', color: d.busy ? '#dc2626' : (d.category === 'bike' ? '#f59e0b' : '#2563eb'), title: d.name, popup: '<b>' + esc(d.name) + '</b><br>' + esc(d.vehicle || '') + ' ' + esc(d.plate || '') + '<br>' + (d.busy ? 'On a ride' : 'Free'), group: 'drivers', z: 500 }));
                    }
                    if (this.layers.rides) {
                        this.rides.forEach((ride) => {
                            const a = [ride.pickup.lat, ride.pickup.lng], b = [ride.dropoff.lat, ride.dropoff.lng];
                            const popup = '<b>Ride #' + ride.id + ' · ' + esc(ride.status.replace('_', ' ')) + '</b><br>' + esc(ride.passenger) + (ride.driver ? ' with ' + esc(ride.driver) : ' — no driver yet') + '<br>' + RideMap.taka(ride.fare);
                            this.map.line([a, b], { color: ride.status === 'searching' ? '#dc2626' : '#2563eb', dashed: ride.status === 'searching', weight: 4, popup, group: 'rides' });
                            this.map.marker({ lat: a[0], lng: a[1], label: 'A', color: '#059669', radius: 9, popup, group: 'rides' });
                            this.map.marker({ lat: b[0], lng: b[1], label: 'B', color: '#0f172a', radius: 9, popup, group: 'rides' });
                            bounds.push(a, b);
                        });
                    }
                    if (fit && bounds.length) { this.map.fit(bounds, 50); }
                },
            }));
        });
    </script>
</x-filament-panels::page>
