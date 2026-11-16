@extends('layouts.app')
@section('title', 'Demand map')
@section('content')
    <p class="mb-5 max-w-3xl text-sm text-slate-600">How many passengers have asked for each route and arrival time. Post a route where the demand is and your seats are wanted from day one.</p>
    <div class="mb-5 flex flex-wrap gap-2"><a href="{{ route('app.map') }}" class="btn btn-primary btn-sm"><x-svg name="map" class="h-4 w-4" /> See it on the map</a></div>
    @if ($assignments->isNotEmpty())
        <section class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="font-semibold text-slate-900">RideMe asks you to serve these routes</h2>
            <ul class="mt-3 grid gap-3 md:grid-cols-2">
                @foreach ($assignments as $assignment)
                    <li class="rounded-xl bg-white p-4 text-sm">
                        <p class="font-semibold text-slate-900">{{ $assignment->commuteRequest->origin_label ?: $assignment->commuteRequest->originArea->name }} → {{ $assignment->commuteRequest->destination_label ?: $assignment->commuteRequest->destinationArea->name }}</p>
                        <p class="text-xs text-slate-600"><span class="capitalize">{{ $assignment->commuteRequest->purpose }}</span> · arrive by {{ substr($assignment->commuteRequest->arrive_by, 0, 5) }}{{ $assignment->note ? ' · '.$assignment->note : '' }}</p>
                        <div class="mt-3 flex items-center gap-3">
                            <a href="{{ route('app.routes.create', ['assignment' => $assignment->id]) }}" class="btn btn-primary btn-sm">Post this route</a>
                            <form method="POST" action="{{ route('app.live.driver.assignment.decline', $assignment) }}" onsubmit="event.preventDefault(); rmHttp(this.action, 'POST').then(() => location.reload())">@csrf <button class="text-xs font-semibold text-slate-500 hover:text-red-600">Not for me</button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @php $peak = max(1, collect($rows)->max('people')); @endphp
        @forelse ($rows as $row)
            <div class="card">
                <div class="flex items-start justify-between gap-3">
                    <div><h2 class="font-semibold text-slate-900">{{ $row['origin'] }} → {{ $row['destination'] }}</h2><p class="text-sm text-slate-600">Arrive by {{ \Illuminate\Support\Carbon::parse($row['arrive_by'])->format('g:i A') }}</p></div>
                    <p class="text-right"><span class="text-3xl font-semibold text-brand-700">{{ $row['people'] }}</span><span class="block text-xs text-slate-500">{{ Str::plural('person', $row['people']) }}</span></p>
                </div>
                <div class="mt-4 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-brand-500" style="width: {{ round($row['people'] / $peak * 100) }}%"></div></div>
                @if ($row['average_max_fare']) <p class="mt-3 text-xs text-slate-500">Will pay up to @taka($row['average_max_fare']) on average</p> @endif
            </div>
        @empty
            <div class="card col-span-full text-center text-sm text-slate-500">No open ride requests right now.</div>
        @endforelse
    </div>
    <a href="{{ route('app.routes.create') }}" class="btn btn-primary mt-6">Post a route</a>
@endsection
