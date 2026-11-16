@extends('layouts.site')
@section('title', 'About')
@section('content')
    @include('pages.partials.page-header', ['eyebrow' => 'About RideMe', 'title' => 'Empty seats on one side. People waiting on the other.', 'lead' => 'RideMe is a fixed-route sharing service for Bangladesh, starting with the daily office commute in Dhaka.'])

    <section class="section">
        <div class="container-page grid gap-12 lg:grid-cols-2">
            <div class="reveal">
                <p class="eyebrow">The problem</p>
                <h2 class="section-title">Hours lost, fares that change by the day</h2>
                <p class="mt-5 leading-relaxed text-slate-600">Office commuters lose hours in traffic and pay fares they cannot predict, while thousands of private cars and bikes travel the same roads with empty seats. Drivers on existing platforms complain of fewer orders and high commissions.</p>
                <p class="mt-4 leading-relaxed text-slate-600">We think the daily commute should work like a timetable, not a negotiation: the same pickup point, the same time, the same fare.</p>
            </div>
            <div class="reveal">
                <p class="eyebrow">Our answer</p>
                <h2 class="section-title">A marketplace for fixed routes</h2>
                <p class="mt-5 leading-relaxed text-slate-600">Passengers post where and when they need to travel. Drivers and owners see that demand and post routes with seats, times and a fare per seat. RideMe matches them for a single day or for a weekly, monthly or yearly plan.</p>
                <p class="mt-4 leading-relaxed text-slate-600">RideMe owns no vehicles. We earn a small commission on each booked seat, plan and rental, and we keep that commission low so drivers stay.</p>
            </div>
        </div>
    </section>

    <section class="section bg-slate-50">
        <div class="container-page">
            <div class="reveal">
                <p class="eyebrow">What we stand for</p>
                <h2 class="section-title">Four promises</h2>
            </div>
            <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['clock', 'Reliability first', 'On-time arrival is the promise. We measure it on every trip and show it before you book.'],
                    ['wallet', 'Honest fares', 'Fares sit inside published limits and stay the same every day.'],
                    ['shield', 'Trust by design', 'Verified people and vehicles, boarding codes, trip sharing and an emergency button.'],
                    ['heart', 'Fair to drivers', 'Low commission, full seats, and morning and evening trips that pair up.'],
                ] as [$icon, $title, $text])
                    <div class="reveal card">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><x-svg :name="$icon" /></span>
                        <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="section">
        <div class="container-page">
            <div class="reveal">
                <p class="eyebrow">How we grow</p>
                <h2 class="section-title">One corridor at a time</h2>
                <p class="section-lead">A matching service only works where there are enough drivers and passengers on the same route, so each step starts only when the one before it works.</p>
            </div>
            <ol class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([['Commute', 'Car and bike seats on office corridors, with boarding codes and ratings.'], ['Plans', 'Weekly, monthly and yearly seat plans with an in-app wallet.'], ['Fleets and buses', 'Owner dashboards, hired drivers and scheduled buses with seat maps.'], ['Intercity and rental', 'City-to-city trips, then rental with a driver and self-drive.']] as $i => [$title, $text])
                    <li class="reveal relative rounded-2xl border border-slate-200 bg-white p-6">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-900 text-sm font-bold text-white">{{ $i + 1 }}</span>
                        <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    @include('pages.partials.cta')
@endsection
