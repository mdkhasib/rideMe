@extends('layouts.app')
@section('title', 'Ride requests')
@section('content')
    @php $mine = $requests->filter(fn ($r) => $r->origin_lat !== null)->map(fn ($r) => ['from' => [$r->origin_lat, $r->origin_lng], 'to' => [$r->destination_lat, $r->destination_lng]])->values(); @endphp
    <div x-data="commutePicker(@js(['points' => $points, 'mine' => $mine]))" class="grid gap-6 lg:grid-cols-[420px_1fr]">
        <div class="space-y-6 self-start">
            <form method="POST" action="{{ route('app.commute.store') }}" class="card space-y-4">
                @csrf
                <input type="hidden" name="origin_lat" :value="origin?.lat"><input type="hidden" name="origin_lng" :value="origin?.lng"><input type="hidden" name="origin_label" :value="origin?.label">
                <input type="hidden" name="destination_lat" :value="destination?.lat"><input type="hidden" name="destination_lng" :value="destination?.lng"><input type="hidden" name="destination_label" :value="destination?.label">

                <div>
                    <h2 class="card-title">Ask for a daily route</h2>
                    <p class="text-sm text-slate-600">Pin where you start and where you go. Drivers and RideMe see the demand on the map and set up a fixed route at your time.</p>
                </div>

                <fieldset>
                    <legend class="label">I travel to</legend>
                    <div class="grid grid-cols-4 gap-2">
                        @foreach (['office' => 'Office', 'school' => 'School', 'university' => 'University', 'other' => 'Other'] as $value => $label)
                            <label class="cursor-pointer rounded-xl border border-slate-300 px-2 py-2 text-center text-xs font-semibold has-checked:border-brand-600 has-checked:bg-brand-50 has-checked:text-brand-800"><input type="radio" name="purpose" value="{{ $value }}" class="sr-only" @checked(old('purpose', 'office') === $value)> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="space-y-3">
                    <button type="button" @click="target = 'origin'" :class="target === 'origin' ? 'border-brand-600 ring-2 ring-brand-500/20' : 'border-slate-300'" class="flex w-full items-center gap-3 rounded-xl border bg-white p-3 text-left"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">A</span><span class="min-w-0"><span class="block text-xs text-slate-500">Start (home)</span><span class="block truncate text-sm font-medium text-slate-900" x-text="origin ? origin.label : 'Tap the map or choose below'"></span></span></button>
                    <button type="button" @click="target = 'destination'" :class="target === 'destination' ? 'border-brand-600 ring-2 ring-brand-500/20' : 'border-slate-300'" class="flex w-full items-center gap-3 rounded-xl border bg-white p-3 text-left"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-bold text-white">B</span><span class="min-w-0"><span class="block text-xs text-slate-500">Destination</span><span class="block truncate text-sm font-medium text-slate-900" x-text="destination ? destination.label : 'Tap the map or choose below'"></span></span></button>
                    <select class="input" @change="choose($event.target.value); $event.target.value = ''" aria-label="Known places"><option value="">Choose a known place…</option><template x-for="point in points" :key="point.id"><option :value="point.id" x-text="point.name"></option></template></select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div><label class="label" for="arrive">Arrive by</label><input id="arrive" type="time" name="arrive_by" value="{{ old('arrive_by', '09:00') }}" class="input" required></div>
                    <div><label class="label" for="maxfare">Most I will pay ৳</label><input id="maxfare" type="number" name="max_fare" value="{{ old('max_fare') }}" min="1" class="input" placeholder="Optional"></div>
                </div>
                <fieldset>
                    <legend class="label">Days</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $day)
                            <label class="cursor-pointer rounded-lg border border-slate-300 px-3 py-1.5 text-sm has-checked:border-brand-600 has-checked:bg-brand-50 has-checked:text-brand-800"><input type="checkbox" name="days_of_week[]" value="{{ $i + 1 }}" class="sr-only" @checked(in_array($i + 1, old('days_of_week', [7, 1, 2, 3, 4])))> {{ $day }}</label>
                        @endforeach
                    </div>
                </fieldset>
                @if (auth()->user()->gender === 'female')
                    <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="women_only" value="1" class="rounded border-slate-300 text-brand-600"> Women-only routes only</label>
                @endif
                <button class="btn btn-primary w-full" :disabled="!origin || !destination">Post request</button>
            </form>

            @forelse ($requests as $request)
                <div class="card">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-semibold text-slate-900">{{ $request->origin_label ?: $request->originArea->name }} → {{ $request->destination_label ?: $request->destinationArea->name }}</h3>
                            <p class="text-sm text-slate-600"><span class="capitalize">{{ $request->purpose }}</span> · arrive by {{ \Illuminate\Support\Carbon::parse($request->arrive_by)->format('g:i A') }} · {{ collect($request->days_of_week)->map(fn ($d) => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d - 1])->implode(', ') }}@if ($request->max_fare) · up to @taka($request->max_fare) @endif</p>
                        </div>
                        <form method="POST" action="{{ route('app.commute.destroy', $request) }}">@csrf @method('DELETE') <button class="text-xs font-semibold text-slate-500 hover:text-red-600">Close</button></form>
                    </div>
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        @forelse ($matches[$request->id] as $match)
                            <div class="flex items-center justify-between gap-3 py-1.5 text-sm">
                                <span><strong class="text-slate-900">{{ $match['title'] }}</strong> · arrives {{ $match['arrives_at'] }} · @taka($match['fare'])@foreach ($match['plans'] as $period => $price) <span class="badge badge-green ml-1">{{ $period }}</span>@endforeach</span>
                                <a class="shrink-0 font-semibold text-brand-700" href="{{ route('app.rides.search', ['from_area_id' => $request->origin_area_id, 'to_area_id' => $request->destination_area_id, 'date' => today()->toDateString()]) }}">See trips</a>
                            </div>
                        @empty
                            <p class="text-sm text-slate-500">No matching route yet. You will be told as soon as a driver posts one.</p>
                        @endforelse
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">Your open requests and the routes that match them appear here.</div>
            @endforelse
        </div>

        <div class="relative">
            <div x-ref="map" class="h-[60vh] min-h-[420px] w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 lg:h-[calc(100vh-9rem)]"></div>
            <p class="pointer-events-none absolute left-3 top-3 z-[500] rounded-full bg-white/95 px-3 py-1 text-xs font-semibold text-slate-700 shadow" x-text="target === 'origin' ? 'Tap to set your start (A)' : 'Tap to set your destination (B)'"></p>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('commutePicker', (config) => ({
                points: config.points, origin: null, destination: null, target: 'origin', map: null, pins: {},
                async init() {
                    this.map = await RideMap.create(this.$refs.map);
                    this.map.onClick((lat, lng) => this.place(this.target, lat, lng));
                    const all = [];
                    config.mine.forEach((m) => { this.map.line([m.from, m.to], { dashed: true, color: '#f59e0b', weight: 3 }); all.push(m.from, m.to); });
                    if (all.length) { this.map.fit(all, 50); }
                },
                nearestName(lat, lng) {
                    let best = null, bestKm = Infinity;
                    this.points.forEach((point) => { const km = RideMap.km([lat, lng], [point.lat, point.lng]); if (km < bestKm) { best = point; bestKm = km; } });
                    return best && bestKm < 3 ? 'Near ' + best.name : 'Pinned location';
                },
                choose(id) { const point = this.points.find((p) => p.id == id); if (point) { this.place(this.target, point.lat, point.lng, point.name); } },
                place(kind, lat, lng, label) {
                    lat = Number(lat.toFixed(6)); lng = Number(lng.toFixed(6));
                    this[kind] = { lat, lng, label: label || this.nearestName(lat, lng) };
                    if (this.pins[kind]) { this.pins[kind].remove(); }
                    this.pins[kind] = this.map.marker({ lat, lng, label: kind === 'origin' ? 'A' : 'B', color: kind === 'origin' ? '#059669' : '#0f172a', radius: 13, draggable: true, z: 1000, onDragEnd: (a, b) => this.place(kind, a, b) });
                    if (kind === 'origin' && !this.destination) { this.target = 'destination'; }
                    this.map.clearGroup('link');
                    if (this.origin && this.destination) {
                        this.map.line([[this.origin.lat, this.origin.lng], [this.destination.lat, this.destination.lng]], { dashed: true, color: '#0f172a', group: 'link' });
                        this.map.fit([[this.origin.lat, this.origin.lng], [this.destination.lat, this.destination.lng]], 60);
                    }
                },
            }));
        });
    </script>
@endpush
