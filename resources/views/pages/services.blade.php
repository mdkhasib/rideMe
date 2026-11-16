@extends('layouts.site')
@section('title', 'Services')
@section('content')
    @include('pages.partials.page-header', ['eyebrow' => 'Services', 'title' => 'Seats, buses, intercity trips and rentals', 'lead' => 'Four services on one account, one wallet and one set of verified drivers and owners.'])

    @php
        $services = [
            ['ondemand', 'bolt', 'On-demand bike and car rides', 'Need to go now? Book a ride in a few taps.',
                ['Pin your pickup and drop-off on the map, or choose a known place.', 'The fare is shown before you book: base fare plus distance, inside limits RideMe sets.', 'The nearest free drivers are asked; the first to accept is on the way, and you follow them live.', 'A 4-digit start code, live trip sharing and an emergency button keep every ride safe.'],
                'Book a ride now', 'app.ride'],
            ['commute', 'car', 'Car and bike seat sharing', 'For the daily office trip and any other regular journey.',
                ['Office-going owners share two or three seats at cost-sharing fares on their own way to work.', 'Professional drivers run full on high-demand routes, several trips a day.', 'Bikers carry one passenger, helmet included.', 'Routes can run at any time of day, on the days the driver chooses, or as a one-off trip.'],
                'Find a seat', 'app.rides.search'],
            ['plans', 'calendar', 'Weekly, monthly and yearly plans', 'Pay once and your seat is reserved on every trip.',
                ['Drivers set a plan price below the day-by-day total, within published discount limits.', 'Skip a day in advance and its value returns to your wallet.', 'Cancel any time; unused days are refunded less a small fee.', 'Plans can renew automatically from your wallet.'],
                'See routes with plans', 'app.rides.search'],
            ['bus', 'bus', 'Scheduled bus', 'A timetable, a seat number and a QR ticket.',
                ['Choose your exact seat on the seat map.', 'Board at any stop and pay for the distance you travel.', 'Fleet owners see every trip; drivers just follow the timetable.', 'Monthly commuter plans on bus routes.'],
                'Find a bus', 'app.rides.search'],
            ['intercity', 'map', 'Intercity and city-to-city', 'Longer trips by car, microbus or coach, booked ahead.',
                ['Boarding and drop points in each city on the way.', 'Luggage allowance and extra-luggage fee shown before you pay.', 'Refund in full a day ahead, half up to six hours before.', 'The same boarding code and live trip sharing as city rides.'],
                'Find an intercity trip', 'app.rides.search'],
            ['rental', 'key', 'Vehicle rental', 'Cars, motorbikes and bicycles by the hour or day.',
                ['With a driver, or self-drive once your NID or passport and licence are verified.', 'The rent and a security deposit are held in your wallet until the owner answers.', 'Vehicle condition is recorded at handover and return.', 'Late returns and approved damage claims come from the deposit; the rest is released.'],
                'Browse rentals', 'app.rentals.search'],
        ];
    @endphp

    <section class="section">
        <div class="container-page space-y-8">
            @foreach ($services as [$id, $icon, $title, $lead, $points, $cta, $route])
                <article id="{{ $id }}" class="reveal grid scroll-mt-24 gap-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10 lg:grid-cols-[1fr_1.3fr]">
                    <div>
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-600 text-white"><x-svg :name="$icon" class="h-7 w-7" /></span>
                        <h2 class="mt-5 text-2xl font-semibold">{{ $title }}</h2>
                        <p class="mt-2 text-slate-600">{{ $lead }}</p>
                        <a href="{{ route($route) }}" class="btn btn-primary mt-6">{{ $cta }} <x-svg name="arrow" class="h-4 w-4" /></a>
                    </div>
                    <ul class="grid gap-3 self-center sm:grid-cols-2">
                        @foreach ($points as $point)
                            <li class="flex items-start gap-3 rounded-xl bg-slate-50 p-4 text-sm text-slate-700"><x-svg name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-600" /> {{ $point }}</li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </div>
    </section>

    @if ($fareRules)
        <section class="section bg-slate-50">
            <div class="container-page">
                <p class="eyebrow">Published limits</p>
                <h2 class="section-title">Fare limits per kilometre</h2>
                <p class="section-lead">Drivers set their own fare per seat between these limits. RideMe reviews and updates them.</p>
                <div class="mt-8 overflow-x-auto rounded-2xl border border-slate-200 bg-white">
                    <table class="table">
                        <thead><tr><th>Vehicle and service</th><th>Minimum per km</th><th>Maximum per km</th><th>Example: 10 km</th></tr></thead>
                        <tbody>
                            @foreach ($fareRules as $rule)
                                <tr>
                                    <td class="font-medium text-slate-900">{{ $rule['label'] }}</td>
                                    <td>@taka($rule['min'])</td>
                                    <td>@taka($rule['max'])</td>
                                    <td>@taka($rule['min'] * 10) – @taka($rule['max'] * 10)</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <div class="pt-20">@include('pages.partials.cta')</div>
@endsection
