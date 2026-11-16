@props(['stops', 'height' => 'h-80', 'from' => null, 'to' => null, 'live' => null])
{{--
    Shows a route on Google Maps: every pickup point as a lettered marker, the start and end highlighted,
    and the driving line between them. $stops is a list of ['name', 'lat', 'lng', 'time' (optional), 'id' (optional)].
    With GOOGLE_MAPS_API_KEY set this is an interactive map; without it, Google's embedded directions map is used.
--}}
@php
    $stops = collect($stops)->values();
    $key = config('services.google_maps.key');
    $coord = fn ($stop) => $stop['lat'].','.$stop['lng'];
    $first = $stops->first();
    $last = $stops->last();
    $middle = $stops->slice(1, -1);
    $embed = 'https://www.google.com/maps?'.http_build_query([
        'saddr' => $coord($first),
        'daddr' => $middle->map($coord)->push($coord($last))->implode(' to:'),
        'output' => 'embed',
    ]);
    $open = 'https://www.google.com/maps/dir/?'.http_build_query(array_filter([
        'api' => 1, 'origin' => $coord($first), 'destination' => $coord($last),
        'waypoints' => $middle->map($coord)->implode('|'), 'travelmode' => 'driving',
    ]));
@endphp
<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-2xl border border-slate-200 bg-white']) }}>
    @if ($key)
        <div class="{{ $height }} w-full bg-slate-100" data-route-map="{{ json_encode(['stops' => $stops, 'from' => $from, 'to' => $to, 'live' => $live]) }}"></div>
        @once
            @push('scripts')
                <script>
                    window.initRouteMaps = function () {
                        document.querySelectorAll('[data-route-map]').forEach(function (element) {
                            var data = JSON.parse(element.dataset.routeMap);
                            var points = data.stops.map(function (s) { return { lat: Number(s.lat), lng: Number(s.lng) }; });
                            var map = new google.maps.Map(element, { center: points[0], zoom: 13, mapTypeControl: false, streetViewControl: false });
                            var bounds = new google.maps.LatLngBounds();
                            var info = new google.maps.InfoWindow();

                            data.stops.forEach(function (stop, index) {
                                var isEnd = index === 0 || index === data.stops.length - 1;
                                var isMine = stop.id && (stop.id === data.from || stop.id === data.to);
                                var marker = new google.maps.Marker({
                                    position: points[index], map: map, title: stop.name,
                                    label: { text: String.fromCharCode(65 + index), color: '#ffffff', fontWeight: '700' },
                                    icon: { path: google.maps.SymbolPath.CIRCLE, scale: isEnd || isMine ? 15 : 11, fillColor: isMine ? '#f59e0b' : (isEnd ? '#059669' : '#334155'), fillOpacity: 1, strokeColor: '#ffffff', strokeWeight: 2 },
                                });
                                marker.addListener('click', function () {
                                    info.setContent('<strong>' + stop.name + '</strong>' + (stop.time ? '<br>' + stop.time : '') + (index === 0 ? '<br>Start' : (index === data.stops.length - 1 ? '<br>End' : '')));
                                    info.open(map, marker);
                                });
                                bounds.extend(points[index]);
                            });

                            if (data.live) {
                                var live = { lat: Number(data.live.lat), lng: Number(data.live.lng) };
                                new google.maps.Marker({ position: live, map: map, title: 'Vehicle now', icon: { path: google.maps.SymbolPath.FORWARD_CLOSED_ARROW, scale: 6, fillColor: '#dc2626', fillOpacity: 1, strokeColor: '#ffffff', strokeWeight: 2 } });
                                bounds.extend(live);
                            }
                            map.fitBounds(bounds, 48);

                            var fallbackLine = function () {
                                new google.maps.Polyline({ path: points, map: map, strokeColor: '#059669', strokeWeight: 5, strokeOpacity: 0.85 });
                            };
                            if (points.length < 2) { return; }
                            new google.maps.DirectionsService().route({
                                origin: points[0], destination: points[points.length - 1],
                                waypoints: points.slice(1, -1).map(function (p) { return { location: p, stopover: true }; }),
                                travelMode: google.maps.TravelMode.DRIVING,
                            }, function (result, status) {
                                if (status !== 'OK') { return fallbackLine(); }
                                new google.maps.DirectionsRenderer({ map: map, directions: result, suppressMarkers: true, preserveViewport: true, polylineOptions: { strokeColor: '#059669', strokeWeight: 5, strokeOpacity: 0.85 } });
                            });
                        });
                    };
                </script>
                <script async defer src="https://maps.googleapis.com/maps/api/js?key={{ $key }}&callback=initRouteMaps"></script>
            @endpush
        @endonce
    @else
        <iframe class="{{ $height }} w-full" src="{{ $embed }}" referrerpolicy="no-referrer-when-downgrade" title="Route on Google Maps" allowfullscreen></iframe>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 text-sm">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-slate-600">
            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-brand-600"></span> Start: <strong class="text-slate-900">{{ $first['name'] }}</strong></span>
            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-slate-800"></span> End: <strong class="text-slate-900">{{ $last['name'] }}</strong></span>
            @if ($middle->isNotEmpty())
                <span>{{ $middle->count() }} pickup {{ Str::plural('point', $middle->count()) }} between</span>
            @endif
        </div>
        <a href="{{ $open }}" target="_blank" rel="noopener" class="btn btn-outline btn-sm"><x-svg name="map" class="h-4 w-4" /> Open in Google Maps</a>
    </div>
</div>
