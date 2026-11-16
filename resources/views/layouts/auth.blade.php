<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') — RideMe</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50">
    <div class="grid min-h-screen lg:grid-cols-2">
        <aside class="relative hidden overflow-hidden bg-brand-950 p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="hero-grid absolute inset-0"></div>
            <div class="absolute -right-24 -top-24 h-80 w-80 rounded-full bg-brand-500/30 blur-3xl"></div>
            <div class="relative"><x-logo light /></div>
            <div class="relative">
                <h2 class="text-4xl font-semibold leading-tight text-white">@yield('aside-title', 'A seat that is yours, every working day.')</h2>
                <ul class="mt-8 space-y-4 text-brand-100">
                    @foreach (['Fixed fares agreed before you travel', 'Verified drivers, vehicles and owners', 'Weekly, monthly and yearly plans', 'Live trip sharing and an emergency button'] as $point)
                        <li class="flex items-center gap-3"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-500/30"><x-svg name="check" class="h-3.5 w-3.5" /></span> {{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            <p class="relative text-sm text-brand-200/70">&copy; {{ date('Y') }} RideMe</p>
        </aside>
        <main class="flex items-center justify-center px-4 py-10 sm:px-8">
            <div class="w-full max-w-md">
                <div class="mb-8 lg:hidden"><x-logo /></div>
                <x-flash />
                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>
