<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') — RideMe</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $user = auth()->user();
    $nav = ['Travel' => [
        ['app.dashboard', 'home', 'Dashboard'], ['app.ride', 'bolt', 'Book a ride now'], ['app.map', 'map', 'Route map'], ['app.rides.search', 'search', 'Find a route seat'], ['app.bookings.index', 'ticket', 'My bookings'], ['app.ride.history', 'clock', 'Ride history'],
        ['app.plans.index', 'calendar', 'My plans'], ['app.commute.index', 'bell', 'Ride requests'], ['app.rentals.search', 'key', 'Rent a vehicle'],
        ['app.rentals.mine', 'doc', 'My rentals'], ['app.wallet', 'wallet', 'Wallet'],
    ]];
    if ($user->hasAnyRole(['driver', 'hired_driver', 'fleet_owner'])) {
        $nav['Driving'] = array_values(array_filter([
            $user->hasRole('driver') ? ['app.driver.console', 'bolt', 'Driver console'] : null,
            $user->hasAnyRole(['driver', 'hired_driver']) ? ['app.driver.trips', 'car', 'My trips'] : null,
            $user->hasAnyRole(['driver', 'fleet_owner']) ? ['app.routes.index', 'route', 'My routes'] : null,
            $user->hasAnyRole(['driver', 'fleet_owner']) ? ['app.demand', 'chart', 'Demand map'] : null,
            $user->hasRole('fleet_owner') ? ['app.fleet', 'bus', 'Fleet overview'] : null,
        ]));
    }
    if ($user->hasRole('rental_owner')) {
        $nav['Rental business'] = [['app.listings', 'key', 'My listings'], ['app.rental-requests', 'doc', 'Rental requests']];
    }
    $nav['Account'] = [['app.verification', 'shield', 'Drive or earn'], ['app.account', 'user', 'Profile'], ['app.notifications', 'bell', 'Notifications']];
    $unread = $user->unreadNotifications()->count();
@endphp
<body class="bg-slate-50" x-data="{ menu: false }">
    <div class="flex min-h-screen">
        {{-- Sidebar --}}
        <div x-show="menu" x-cloak @click="menu = false" class="fixed inset-0 z-40 bg-slate-900/50 lg:hidden"></div>
        <aside :class="menu ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-slate-200 bg-white transition lg:static lg:translate-x-0">
            <div class="flex h-16 items-center border-b border-slate-200 px-5"><x-logo /></div>
            <nav class="flex-1 space-y-6 overflow-y-auto p-4" aria-label="Dashboard">
                @foreach ($nav as $heading => $links)
                    <div>
                        <p class="mb-2 px-3 text-[11px] font-semibold uppercase tracking-widest text-slate-400">{{ $heading }}</p>
                        <div class="space-y-0.5">
                            @foreach ($links as [$route, $icon, $label])
                                <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($route) ? 'nav-link-active' : '' }}">
                                    <x-svg :name="$icon" class="h-[18px] w-[18px]" /> {{ $label }}
                                    @if ($route === 'app.notifications' && $unread)
                                        <span class="ml-auto rounded-full bg-red-500 px-1.5 text-[10px] font-bold text-white">{{ $unread }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>
            <div class="border-t border-slate-200 p-4">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-bold text-brand-800">{{ Str::of($user->name)->explode(' ')->map(fn ($p) => Str::substr($p, 0, 1))->take(2)->implode('') }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                        <p class="truncate text-xs text-slate-500">{{ $user->getRoleNames()->map(fn ($r) => str_replace('_', ' ', $r))->implode(' · ') }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="mt-3">@csrf <button class="btn btn-outline btn-sm w-full">Sign out</button></form>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-8">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" class="btn btn-ghost btn-sm lg:hidden" @click="menu = true" aria-label="Open menu"><x-svg name="menu" /></button>
                    <h1 class="truncate text-lg font-semibold">@yield('title', 'Dashboard')</h1>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('app.wallet') }}" class="hidden items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-800 sm:flex"><x-svg name="wallet" class="h-4 w-4 text-brand-600" /> @taka(app(\App\Services\WalletService::class)->balance($user))</a>
                    <form method="POST" action="{{ route('app.sos') }}" onsubmit="event.preventDefault(); if (confirm('Send an emergency alert to RideMe support and your emergency contact?')) { submitWithLocation(this); }">
                        @csrf
                        <input type="hidden" name="lat"><input type="hidden" name="lng">
                        <button class="btn btn-danger btn-sm" title="Emergency alert"><x-svg name="alert" class="h-4 w-4" /> SOS</button>
                    </form>
                </div>
            </header>
            <main class="flex-1 p-4 sm:p-8">
                <div class="mx-auto max-w-6xl">
                    <x-flash />
                    @yield('content')
                </div>
            </main>
        </div>
    </div>
    <script>window.RIDEME = { googleKey: @json(config('services.google_maps.key')) };</script>
    <script src="{{ asset('js/rideme-map.js') }}"></script>
    @stack('scripts')
</body>
</html>
