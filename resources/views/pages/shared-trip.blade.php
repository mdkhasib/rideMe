@extends('layouts.site')
@section('title', 'Follow a trip')
@section('content')
    <section class="section bg-slate-50">
        <div class="container-page max-w-2xl">
            <div class="card sm:p-8">
                <div class="flex items-center justify-between">
                    <p class="eyebrow">Shared trip</p>
                    <x-status :value="$trip['status']" />
                </div>
                <h1 class="mt-3 text-2xl font-semibold">{{ $trip['passenger'] }} is travelling on {{ $trip['route'] }}</h1>
                <dl class="mt-6 grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">Departure</dt><dd class="font-medium text-slate-900">{{ $trip['departure_at']->format('D, j M · g:i A') }}</dd></div>
                    <div><dt class="text-slate-500">Driver</dt><dd class="font-medium text-slate-900">{{ $trip['driver'] }}</dd></div>
                    <div><dt class="text-slate-500">Vehicle</dt><dd class="font-medium text-slate-900">{{ $trip['vehicle']['model'] }} · {{ $trip['vehicle']['plate'] }}</dd></div>
                    <div><dt class="text-slate-500">Passenger status</dt><dd><x-status :value="$trip['booking_status']" /></dd></div>
                </dl>
                @if ($trip['location'])
                    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200">
                        <iframe class="h-72 w-full" title="Vehicle position" src="https://www.google.com/maps?q={{ $trip['location']->lat }},{{ $trip['location']->lng }}&z=15&output=embed"></iframe>
                        <p class="border-t border-slate-200 px-4 py-2 text-xs text-slate-500">Last position {{ $trip['location']->recorded_at->diffForHumans() }}</p>
                    </div>
                @else
                    <p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">The vehicle’s position appears here once the trip has started.</p>
                @endif
            </div>
        </div>
    </section>
@endsection
