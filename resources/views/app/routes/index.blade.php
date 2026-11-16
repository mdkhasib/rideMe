@extends('layouts.app')
@section('title', 'My routes')
@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Each route creates a trip for every day it runs, a month ahead.</p>
        <div class="flex gap-2"><a href="{{ route('app.demand') }}" class="btn btn-outline"><x-svg name="chart" class="h-4 w-4" /> Demand map</a><a href="{{ route('app.routes.create') }}" class="btn btn-primary">+ Post a route</a></div>
    </div>
    <div class="space-y-5">
        @forelse ($plans as $plan)
            <div class="card grid gap-6 lg:grid-cols-[1.2fr_1fr]">
                <div>
                    <div class="flex flex-wrap items-center gap-2"><x-status :value="$plan->status" /><span class="badge badge-blue">{{ $plan->service_type }}</span>@if ($plan->women_only) <span class="badge badge-amber">Women only</span> @endif</div>
                    <h2 class="mt-2 text-lg font-semibold">{{ $plan->title }}</h2>
                    <p class="text-sm text-slate-600">{{ \Illuminate\Support\Carbon::parse($plan->departure_time)->format('g:i A') }} · {{ collect($plan->days_of_week)->map(fn ($d) => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$d - 1])->implode(', ') }} · {{ $plan->distance_km }} km</p>
                    <p class="mt-1 text-sm text-slate-600">{{ $plan->vehicle->model }} {{ $plan->vehicle->plate }} · driver {{ $plan->driver->name }}</p>
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Fare / seat</dt><dd class="font-semibold text-slate-900">@taka($plan->fare_per_seat)</dd></div>
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Seats</dt><dd class="font-semibold text-slate-900">{{ $plan->seats_offered }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Seats sold ahead</dt><dd class="font-semibold text-slate-900">{{ (int) $plan->seats_sold }}</dd></div>
                        <div class="rounded-xl bg-slate-50 p-3"><dt class="text-xs text-slate-500">Active plans</dt><dd class="font-semibold text-slate-900">{{ $plan->subscriptions_count }}</dd></div>
                    </dl>
                    <form method="POST" action="{{ route('app.routes.toggle', $plan) }}" class="mt-4">@csrf <button class="btn btn-outline btn-sm">{{ $plan->status === 'active' ? 'Pause route' : 'Resume route' }}</button></form>
                </div>
                <x-route-map :stops="$plan->mapStops()" height="h-56" />
            </div>
        @empty
            <div class="card text-center">
                <p class="font-semibold text-slate-900">You have not posted a route yet</p>
                <p class="mt-1 text-sm text-slate-600">Check the demand map to see where passengers are waiting, then post your route.</p>
                <a href="{{ route('app.routes.create') }}" class="btn btn-primary btn-sm mt-4">Post a route</a>
            </div>
        @endforelse
    </div>
@endsection
