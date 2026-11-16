<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'RideMe') — Fixed-route rides, buses and rentals</title>
    <meta name="description" content="@yield('description', 'RideMe matches commuters with cars, bikes and buses on fixed routes at fixed fares, with weekly and monthly plans, intercity trips and vehicle rental.')">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col">
    <header x-data="{ open: false, scrolled: false }" @scroll.window="scrolled = window.scrollY > 8"
            :class="scrolled ? 'border-slate-200 bg-white/90 shadow-sm backdrop-blur' : 'border-transparent bg-white'"
            class="sticky top-0 z-40 border-b transition">
        <div class="container-page flex h-16 items-center justify-between">
            <x-logo />
            <nav class="hidden items-center gap-1 md:flex" aria-label="Main">
                @foreach (['home' => 'Home', 'services' => 'Services', 'features' => 'Features', 'about' => 'About', 'contact' => 'Contact'] as $route => $label)
                    <a href="{{ route($route) }}" class="rounded-lg px-3 py-2 text-sm font-medium transition {{ request()->routeIs($route) ? 'text-brand-700' : 'text-slate-600 hover:text-slate-900' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div class="hidden items-center gap-2 md:flex">
                @auth
                    <a href="{{ route('app.dashboard') }}" class="btn btn-primary">My dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-ghost">Sign in</a>
                    <a href="{{ route('register') }}" class="btn btn-primary">Get started</a>
                @endauth
            </div>
            <button type="button" class="btn btn-ghost md:hidden" @click="open = !open" :aria-expanded="open" aria-label="Menu">
                <x-svg name="menu" x-show="!open" /><x-svg name="x" x-show="open" x-cloak />
            </button>
        </div>
        <div x-show="open" x-cloak x-transition class="border-t border-slate-200 bg-white md:hidden">
            <div class="container-page space-y-1 py-4">
                @foreach (['home' => 'Home', 'services' => 'Services', 'features' => 'Features', 'about' => 'About', 'contact' => 'Contact'] as $route => $label)
                    <a href="{{ route($route) }}" class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $label }}</a>
                @endforeach
                <div class="flex gap-2 pt-3">
                    @auth
                        <a href="{{ route('app.dashboard') }}" class="btn btn-primary flex-1">My dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-outline flex-1">Sign in</a>
                        <a href="{{ route('register') }}" class="btn btn-primary flex-1">Get started</a>
                    @endauth
                </div>
            </div>
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="bg-slate-950 text-slate-400">
        <div class="container-page grid gap-10 py-14 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <x-logo light />
                <p class="mt-4 max-w-sm text-sm leading-relaxed">A guaranteed seat at a fixed fare for commuters, and a full vehicle on a familiar route for drivers and owners.</p>
                <p class="mt-4 text-sm">Dhaka, Bangladesh</p>
            </div>
            @foreach ([
                'Ride' => [['Book a ride now', route('app.ride')], ['Find a route seat', route('app.rides.search')], ['Weekly & monthly plans', route('services').'#plans'], ['Bus & intercity', route('services').'#bus'], ['Rent a vehicle', route('app.rentals.search')]],
                'Earn' => [['Drive with RideMe', route('register', ['as' => 'driver'])], ['Run a fleet', route('register', ['as' => 'fleet_owner'])], ['List a vehicle for rent', route('register', ['as' => 'rental_owner'])]],
                'Company' => [['About', route('about')], ['Features', route('features')], ['Contact', route('contact')], ['Sign in', route('login')]],
            ] as $heading => $links)
                <div>
                    <h3 class="text-sm font-semibold text-white">{{ $heading }}</h3>
                    <ul class="mt-4 space-y-2.5 text-sm">
                        @foreach ($links as [$label, $url])
                            <li><a href="{{ $url }}" class="transition hover:text-white">{{ $label }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
        <div class="border-t border-white/10">
            <div class="container-page flex flex-col items-center justify-between gap-2 py-6 text-xs sm:flex-row">
                <p>&copy; {{ date('Y') }} RideMe. All rights reserved.</p>
                <p>Fares are set within limits published by RideMe.</p>
            </div>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
