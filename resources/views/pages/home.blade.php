@extends('layouts.site')
@section('title', 'RideMe')
@section('content')
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-brand-950 text-white">
        <div class="hero-grid absolute inset-0"></div>
        <div class="absolute -left-32 top-0 h-96 w-96 rounded-full bg-brand-500/25 blur-3xl"></div>
        <div class="absolute -right-24 bottom-0 h-96 w-96 rounded-full bg-accent-500/15 blur-3xl"></div>

        <div class="container-page relative grid items-center gap-12 py-16 lg:grid-cols-2 lg:py-24">
            <div class="animate-rise">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium text-brand-200">
                    <span class="h-1.5 w-1.5 rounded-full bg-accent-400"></span> Rides now · Daily routes · Buses · Rentals
                </span>
                <h1 class="mt-5 text-4xl font-semibold leading-[1.08] text-white sm:text-5xl lg:text-6xl">Your seat, your time,<br><span class="text-brand-400">your fare.</span> Every day.</h1>
                <p class="mt-5 max-w-xl text-lg text-brand-100/90">RideMe matches commuters with verified drivers on fixed routes. Book one day or take a weekly, monthly or yearly plan — the fare is agreed before you travel.</p>

                <form method="GET" action="{{ route('app.rides.search') }}" class="mt-8 rounded-2xl bg-white p-3 shadow-2xl shadow-black/30 sm:p-4">
                    <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                        <div>
                            <label for="hero-from" class="mb-1 block text-xs font-semibold text-slate-500">From</label>
                            <select id="hero-from" name="from_area_id" class="input" required>
                                <option value="">Pickup area</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}">{{ $area->name }}, {{ $area->city->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="hero-to" class="mb-1 block text-xs font-semibold text-slate-500">To</label>
                            <select id="hero-to" name="to_area_id" class="input" required>
                                <option value="">Drop area</option>
                                @foreach ($areas as $area)
                                    <option value="{{ $area->id }}">{{ $area->name }}, {{ $area->city->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="hero-date" class="mb-1 block text-xs font-semibold text-slate-500">Date</label>
                            <input id="hero-date" type="date" name="date" value="{{ today()->toDateString() }}" min="{{ today()->toDateString() }}" class="input" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-accent btn-lg mt-3 w-full"><x-svg name="search" /> Find a ride</button>
                </form>
                <p class="mt-4 text-sm text-brand-200/80">Want to earn instead? <a href="{{ route('register', ['as' => 'driver']) }}" class="font-semibold text-white underline decoration-accent-400 underline-offset-4">Register as a driver or owner</a></p>
            </div>

            {{-- Product preview card --}}
            <div class="relative mx-auto w-full max-w-md animate-float lg:ml-auto">
                <div class="rounded-3xl bg-white p-5 text-slate-700 shadow-2xl shadow-black/40">
                    <div class="flex items-center justify-between">
                        <span class="badge badge-green">Confirmed</span>
                        <span class="text-xs text-slate-500">Monday · 8:30 AM</span>
                    </div>
                    <h3 class="mt-3 text-lg font-semibold">Bashundhara → Gulshan 1</h3>
                    <ol class="relative mt-4 space-y-3 border-l-2 border-dashed border-slate-200 pl-5 text-sm">
                        @foreach ([['Bashundhara Gate', '8:30', 'bg-brand-600'], ['Gulshan 2 Circle', '8:50', 'bg-slate-700'], ['Gulshan 1 Circle', '9:00', 'bg-brand-600']] as [$name, $time, $dot])
                            <li class="relative flex justify-between"><span class="absolute -left-[27px] top-1 h-3 w-3 rounded-full border-2 border-white {{ $dot }}"></span><span class="font-medium text-slate-900">{{ $name }}</span><span class="tabular-nums text-slate-500">{{ $time }}</span></li>
                        @endforeach
                    </ol>
                    <div class="mt-5 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-slate-50 p-2.5"><p class="text-[11px] text-slate-500">Fare</p><p class="font-semibold text-slate-900">৳100</p></div>
                        <div class="rounded-xl bg-slate-50 p-2.5"><p class="text-[11px] text-slate-500">Seats left</p><p class="font-semibold text-slate-900">2</p></div>
                        <div class="rounded-xl bg-brand-50 p-2.5"><p class="text-[11px] text-brand-700">Boarding code</p><p class="font-mono font-semibold tracking-widest text-brand-800">4821</p></div>
                    </div>
                    <div class="mt-4 flex items-center gap-3 rounded-xl border border-slate-200 p-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-800">KU</span>
                        <div class="flex-1 text-sm"><p class="font-semibold text-slate-900">Verified driver</p><p class="text-xs text-slate-500">Toyota Axio · on time 98%</p></div>
                        <span class="flex items-center gap-1 text-sm font-semibold text-slate-900"><x-svg name="star" class="h-4 w-4 fill-accent-400 text-accent-400" /> 4.9</span>
                    </div>
                </div>
                <div class="absolute -bottom-5 -left-5 hidden rounded-2xl bg-accent-400 px-4 py-3 text-sm font-semibold text-slate-900 shadow-xl sm:block">Monthly plan · save up to 25%</div>
            </div>
        </div>
    </section>

    {{-- Live numbers --}}
    <section class="border-b border-slate-200 bg-white">
        <div class="container-page grid grid-cols-2 gap-6 py-10 lg:grid-cols-4">
            @foreach ([['routes', 'Routes running', 'route'], ['points', 'Fixed pickup points', 'pin'], ['cities', 'Cities connected', 'map'], ['rentals', 'Vehicles to rent', 'key']] as [$key, $label, $icon])
                <div class="flex items-center gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-700"><x-svg :name="$icon" class="h-6 w-6" /></span>
                    <div>
                        <p class="text-3xl font-semibold tabular-nums text-slate-900" x-data="counter({{ $stats[$key] }})" x-text="value">{{ $stats[$key] }}</p>
                        <p class="text-sm text-slate-500">{{ $label }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Services --}}
    <section class="section bg-slate-50" x-data="{ tab: 'commute' }">
        <div class="container-page">
            <div class="reveal">
                <p class="eyebrow">Services</p>
                <h2 class="section-title">One account for every way to travel</h2>
                <p class="section-lead">Share a car or bike to the office, take a scheduled bus, travel between cities, or rent a vehicle for the day.</p>
            </div>
            @php
                $services = [
                    'ondemand' => ['bolt', 'On-demand ride', 'Need to go right now? Pin your pickup and drop-off on the map, see the fare before you book, and a nearby bike or car driver accepts in minutes.', ['Bike or car, priced upfront', 'Follow your driver live on the map', 'A start code keeps you in the right vehicle']],
                    'commute' => ['car', 'Car & bike seats', 'Office-going owners and professional drivers post their routes. You pick a fixed pickup point, a time and a fare you like.', ['Book a single day or subscribe', 'Arrival window, not a vague ETA', 'Women-only routes with female drivers']],
                    'bus' => ['bus', 'Scheduled bus', 'Buses and microbuses on a timetable with a seat that is yours. Pay only for the part of the route you travel.', ['Pick your seat on a live seat map', 'QR ticket and boarding code', 'Monthly commuter plans']],
                    'intercity' => ['map', 'Intercity', 'City-to-city trips by car or coach, bookable in advance, with clear luggage and cancellation rules.', ['Board at any stop on the way', 'Luggage allowance shown up front', 'Staged refunds if plans change']],
                    'rental' => ['key', 'Rental', 'Rent a car, motorbike or bicycle by the hour or day — with a driver, or drive it yourself once verified.', ['Deposit held and released in-app', 'Handover and return recorded', 'Cycles need no licence']],
                ];
            @endphp
            <div class="mt-10 flex flex-wrap gap-2" role="tablist">
                @foreach ($services as $key => [$icon, $name])
                    <button type="button" role="tab" @click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'"
                            :class="tab === '{{ $key }}' ? 'bg-slate-900 text-white shadow' : 'bg-white text-slate-600 hover:text-slate-900'"
                            class="flex cursor-pointer items-center gap-2 rounded-full border border-slate-200 px-4 py-2 text-sm font-semibold transition">
                        <x-svg :name="$icon" class="h-4 w-4" /> {{ $name }}
                    </button>
                @endforeach
            </div>
            @foreach ($services as $key => [$icon, $name, $text, $points])
                <div x-show="tab === '{{ $key }}'" @if (! $loop->first) x-cloak @endif x-transition.opacity class="mt-6 grid gap-8 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10 lg:grid-cols-2">
                    <div>
                        <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-600 text-white"><x-svg :name="$icon" class="h-7 w-7" /></span>
                        <h3 class="mt-5 text-2xl font-semibold">{{ $name }}</h3>
                        <p class="mt-3 text-slate-600">{{ $text }}</p>
                        <a href="{{ route('services') }}#{{ $key }}" class="mt-6 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-700 hover:gap-2.5">How it works <x-svg name="arrow" class="h-4 w-4" /></a>
                    </div>
                    <ul class="space-y-3 self-center">
                        @foreach ($points as $point)
                            <li class="flex items-center gap-3 rounded-xl bg-slate-50 px-4 py-3 text-sm font-medium text-slate-800"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-100 text-brand-700"><x-svg name="check" class="h-3.5 w-3.5" /></span> {{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>

    {{-- How it works --}}
    <section class="section" x-data="{ who: 'passenger' }">
        <div class="container-page">
            <div class="reveal flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                <div>
                    <p class="eyebrow">How it works</p>
                    <h2 class="section-title">Three steps, whoever you are</h2>
                </div>
                <div class="inline-flex rounded-full border border-slate-200 bg-slate-50 p-1 text-sm font-semibold">
                    @foreach (['passenger' => 'Passenger', 'driver' => 'Driver', 'owner' => 'Owner'] as $key => $label)
                        <button type="button" @click="who = '{{ $key }}'" :class="who === '{{ $key }}' ? 'bg-white text-slate-900 shadow' : 'text-slate-500'" class="cursor-pointer rounded-full px-5 py-2 transition">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            @php
                $steps = [
                    'passenger' => [['search', 'Tell us your trip', 'Pick your pickup and drop areas and the day. Or post a request and let drivers come to the demand.'], ['ticket', 'Book a seat or a plan', 'Choose a route by fare, arrival time and the driver’s punctuality. Pay from your wallet or in cash.'], ['shield', 'Board with your code', 'Meet the vehicle at the pickup point, give your 4-digit code, and share the live trip with family.']],
                    'driver' => [['doc', 'Register and get verified', 'Upload your NID or passport, driving licence and vehicle papers. We review them before you can drive.'], ['route', 'Post your route', 'Choose pickup points, time, seats and a fare inside the published limits. Offer weekly or monthly plans.'], ['wallet', 'Drive and get paid', 'See who boards where, confirm with their code, and withdraw your earnings to bKash, Nagad or bank.']],
                    'owner' => [['users', 'Add vehicles and drivers', 'Register your cars or buses and add verified drivers to your fleet by phone number.'], ['calendar', 'Set the timetable', 'Create routes and assign a driver to each. Drivers only see their trips and passengers — never the money.'], ['chart', 'Watch it run', 'Follow today’s trips, seats sold and live position, and see earnings per vehicle and driver.']],
                ];
            @endphp
            @foreach ($steps as $key => $items)
                <div x-show="who === '{{ $key }}'" @if (! $loop->first) x-cloak @endif x-transition.opacity class="mt-10 grid gap-6 md:grid-cols-3">
                    @foreach ($items as $i => [$icon, $title, $text])
                        <div class="card relative overflow-hidden transition hover:-translate-y-1 hover:shadow-lg">
                            <span class="absolute -right-3 -top-5 text-8xl font-bold text-slate-100">{{ $i + 1 }}</span>
                            <span class="relative flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700"><x-svg :name="$icon" class="h-6 w-6" /></span>
                            <h3 class="relative mt-5 text-lg font-semibold">{{ $title }}</h3>
                            <p class="relative mt-2 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>

    {{-- Fare estimator --}}
    @if ($fareRules)
        <section class="section bg-slate-950 text-white">
            <div class="container-page grid items-center gap-12 lg:grid-cols-2">
                <div class="reveal">
                    <p class="eyebrow text-brand-400">Fair, published fares</p>
                    <h2 class="section-title text-white">Know the fare range before you book</h2>
                    <p class="section-lead text-slate-300">Every driver sets a fare per seat inside a minimum and maximum that RideMe publishes for each vehicle type. No bargaining, no surge.</p>
                    <ul class="mt-6 space-y-3 text-sm text-slate-300">
                        <li class="flex items-center gap-3"><x-svg name="check" class="h-4 w-4 text-brand-400" /> The same fare every day on the same route</li>
                        <li class="flex items-center gap-3"><x-svg name="check" class="h-4 w-4 text-brand-400" /> Lower cost-sharing caps for office-going owners and bikers</li>
                        <li class="flex items-center gap-3"><x-svg name="check" class="h-4 w-4 text-brand-400" /> Weekly, monthly and yearly plans cost less per trip</li>
                    </ul>
                </div>
                <div class="reveal rounded-3xl bg-white p-6 text-slate-700 shadow-2xl sm:p-8" x-data="fareEstimator(@js($fareRules))">
                    <h3 class="text-lg font-semibold">Fare estimator</h3>
                    <label for="fare-type" class="label mt-5">Vehicle and service</label>
                    <select id="fare-type" x-model="key" class="input">
                        @foreach ($fareRules as $rule)
                            <option value="{{ $rule['key'] }}">{{ $rule['label'] }}</option>
                        @endforeach
                    </select>
                    <label for="fare-km" class="label mt-5 flex justify-between"><span>Distance</span><span class="font-semibold text-brand-700"><span x-text="km"></span> km</span></label>
                    <input id="fare-km" type="range" min="1" max="300" x-model.number="km" class="w-full accent-brand-600">
                    <div class="mt-6 rounded-2xl bg-brand-50 p-5 text-center" x-show="rule">
                        <p class="text-xs font-semibold uppercase tracking-wide text-brand-700">Fare per seat</p>
                        <p class="mt-1 text-3xl font-semibold text-slate-900">৳<span x-text="taka(rule.min)"></span> – ৳<span x-text="taka(rule.max)"></span></p>
                        <p class="mt-1 text-xs text-slate-500">Drivers choose a fare inside this range.</p>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- Trust --}}
    <section class="section">
        <div class="container-page">
            <div class="reveal text-center">
                <p class="eyebrow">Safety and reliability</p>
                <h2 class="section-title">Built so you arrive on time, safely</h2>
            </div>
            <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['shield', 'Everyone is verified', 'NID or passport, driving licence and vehicle papers are checked before anyone can drive or rent out a vehicle.'],
                    ['clock', 'Punctuality is measured', 'Each trip is compared with its arrival window. Drivers carry an on-time score you can see before booking.'],
                    ['ticket', 'Boarding code', 'A 4-digit code or QR ticket confirms the right passenger is in the right vehicle.'],
                    ['map', 'Live trip sharing', 'Send family a link to follow the trip on the map, without sharing anyone else’s details.'],
                    ['alert', 'Emergency button', 'One tap alerts RideMe support and texts your emergency contact with your location.'],
                    ['heart', 'Women-only option', 'Routes run by female drivers that only female passengers can book.'],
                ] as [$icon, $title, $text])
                    <div class="reveal card transition hover:border-brand-300 hover:shadow-md">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-900 text-white"><x-svg :name="$icon" /></span>
                        <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Earn --}}
    <section class="section bg-slate-50">
        <div class="container-page">
            <div class="reveal">
                <p class="eyebrow">Earn with RideMe</p>
                <h2 class="section-title">Fill your empty seats. Put idle vehicles to work.</h2>
            </div>
            <div class="mt-10 grid gap-6 lg:grid-cols-3">
                @foreach ([
                    ['driver', 'car', 'Drivers', 'Going to the office anyway? Share the cost. Driving for a living? Run full on routes where people are already waiting.', 'Register as a driver'],
                    ['fleet_owner', 'bus', 'Fleet owners', 'Put cars and buses on fixed timetables with hired drivers, and follow every trip and taka from one screen.', 'Register a fleet'],
                    ['rental_owner', 'key', 'Rental owners', 'List a car, motorbike or bicycle by the hour or day. Deposits, handover records and damage claims are handled in-app.', 'List a vehicle'],
                ] as [$as, $icon, $title, $text, $cta])
                    <div class="reveal flex flex-col rounded-3xl border border-slate-200 bg-white p-7 shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-accent-400/20 text-accent-600"><x-svg :name="$icon" class="h-6 w-6" /></span>
                        <h3 class="mt-5 text-xl font-semibold">{{ $title }}</h3>
                        <p class="mt-2 flex-1 text-sm leading-relaxed text-slate-600">{{ $text }}</p>
                        <a href="{{ route('register', ['as' => $as]) }}" class="btn btn-outline mt-6 self-start">{{ $cta }} <x-svg name="arrow" class="h-4 w-4" /></a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- FAQ --}}
    <section class="section">
        <div class="container-page grid gap-12 lg:grid-cols-[1fr_1.4fr]">
            <div class="reveal">
                <p class="eyebrow">Questions</p>
                <h2 class="section-title">Good to know</h2>
                <p class="section-lead">Can’t find what you need? <a href="{{ route('contact') }}" class="font-semibold text-brand-700 underline underline-offset-4">Ask us</a>.</p>
            </div>
            <div class="space-y-3" x-data="{ open: 0 }">
                @foreach ([
                    ['Is it door-to-door?', 'No. Routes use fixed pickup points so they stay fast and predictable. You choose the pickup point closest to you and see it on the map.'],
                    ['What if the driver cancels?', 'You are refunded in full to your wallet straight away, and the cancellation counts against the driver’s record.'],
                    ['What happens if I miss the vehicle?', 'The driver waits a few minutes at your pickup point. After that the seat is marked as a no-show and the fare is still charged.'],
                    ['Can I cancel a booking?', 'Yes. City rides are refunded in full up to two hours before departure. Intercity trips refund in stages depending on how early you cancel.'],
                    ['How do plans work?', 'A weekly, monthly or yearly plan reserves your seat on every trip in the period for one payment. You can skip a limited number of days for credit.'],
                    ['Who can rent a vehicle to drive themselves?', 'Anyone with a verified NID or passport and, for cars and motorbikes, a verified driving licence. Bicycles need no licence.'],
                ] as $i => [$q, $a])
                    <div class="rounded-2xl border border-slate-200 bg-white">
                        <button type="button" @click="open = open === {{ $i }} ? null : {{ $i }}" class="flex w-full cursor-pointer items-center justify-between gap-4 px-5 py-4 text-left font-semibold text-slate-900" :aria-expanded="open === {{ $i }}">
                            {{ $q }}
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-600 transition" :class="open === {{ $i }} && 'rotate-45 bg-brand-100 text-brand-700'">+</span>
                        </button>
                        <div x-show="open === {{ $i }}" @if ($i) x-cloak @endif x-transition.opacity class="px-5 pb-5 text-sm leading-relaxed text-slate-600">{{ $a }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @include('pages.partials.cta')
@endsection
