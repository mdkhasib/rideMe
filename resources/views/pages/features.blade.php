@extends('layouts.site')
@section('title', 'Features')
@section('content')
    @include('pages.partials.page-header', ['eyebrow' => 'Features', 'title' => 'Everything needed to run a commute, a fleet or a rental', 'lead' => 'What each kind of user gets on RideMe.'])

    @php
        $groups = [
            ['For passengers', 'users', [
                ['bolt', 'Book a ride now', 'Bike or car in minutes, with the fare shown upfront and your driver on the map.'],
                ['map', 'Route requests on the map', 'Pin where you travel to work, school or university; drivers and RideMe see the demand and build a daily route.'],
                ['search', 'Search by area and date', 'Find routes that pass your pickup area and then your destination, sorted by punctuality and fare.'],
                ['pin', 'Routes on the map', 'See every pickup point, where the route starts and ends, and where you get on and off.'],
                ['ticket', 'Seat booking', 'Book one or more seats; on buses pick the exact seats.'],
                ['calendar', 'Seat plans', 'Weekly, monthly and yearly plans with skip days and auto-renew.'],
                ['bell', 'Ride requests', 'Post the trip you need. Drivers see the demand and matching routes are suggested to you.'],
                ['wallet', 'Wallet', 'Top up, pay, receive refunds and see every transaction.'],
            ]],
            ['For drivers', 'car', [
                ['bolt', 'On-demand console', 'Go online, get ride offers near you, and earn between your fixed routes.'],
                ['route', 'Route posting', 'Pickup points, time, days, seats and fare — at any time of day, or as a one-off trip.'],
                ['chart', 'Demand map', 'See how many people want each corridor and arrival time before you post.'],
                ['users', 'Trip manifest', 'Who boards at which stop, with seats and any cash to collect.'],
                ['check', 'Boarding and no-show', 'Confirm passengers by code; mark a no-show after the waiting time.'],
                ['clock', 'Punctuality score', 'Arrive inside the window and your score brings you more bookings.'],
                ['wallet', 'Payouts', 'Earnings settle per trip; withdraw to bKash, Nagad or bank.'],
            ]],
            ['For fleet and rental owners', 'bus', [
                ['users', 'Hired drivers', 'Add verified drivers by phone. They see only their trips and passengers.'],
                ['map', 'Live operations', 'Today’s trips with status, seats sold and the vehicle’s last position.'],
                ['chart', 'Earnings by vehicle and driver', 'Fares, commission and net income for any period.'],
                ['key', 'Rental listings', 'Hourly and daily prices, deposit, with-driver or self-drive.'],
                ['doc', 'Handover records', 'Odometer, fuel and notes recorded at pickup and return.'],
                ['shield', 'Deposit and claims', 'Late fees and approved damage claims come from the deposit.'],
            ]],
            ['Safety for everyone', 'shield', [
                ['shield', 'Document verification', 'NID or passport, licence and vehicle papers, with expiry tracking.'],
                ['map', 'Trip sharing', 'A link for family to follow the trip live.'],
                ['alert', 'Emergency button', 'Alerts support and your emergency contact with your location.'],
                ['heart', 'Women-only routes', 'Female drivers and female passengers only.'],
                ['star', 'Two-way ratings', 'Passengers and drivers rate each other after every ride.'],
                ['phone', 'Private contact details', 'Phone numbers are shared only while a booking is live.'],
            ]],
        ];
    @endphp

    <section class="section">
        <div class="container-page space-y-16">
            @foreach ($groups as [$heading, $icon, $features])
                <div>
                    <div class="reveal flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-600 text-white"><x-svg :name="$icon" /></span>
                        <h2 class="text-2xl font-semibold">{{ $heading }}</h2>
                    </div>
                    <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($features as [$featureIcon, $title, $text])
                            <div class="reveal card transition hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md">
                                <x-svg :name="$featureIcon" class="h-6 w-6 text-brand-600" />
                                <h3 class="mt-3 font-semibold">{{ $title }}</h3>
                                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    @include('pages.partials.cta')
@endsection
