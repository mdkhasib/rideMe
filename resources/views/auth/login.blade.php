@extends('layouts.auth')
@section('title', 'Sign in')
@section('content')
    <h1 class="text-2xl font-semibold">Sign in</h1>
    <p class="mt-2 text-sm text-slate-600">New to RideMe? <a href="{{ route('register') }}" class="font-semibold text-brand-700 hover:underline">Create an account</a></p>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="phone" class="label">Mobile number</label>
            <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="username" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" class="input" required autofocus>
        </div>
        <div x-data="{ show: false }">
            <label for="password" class="label">Password</label>
            <div class="relative">
                <input id="password" name="password" :type="show ? 'text' : 'password'" autocomplete="current-password" class="input pr-16" required>
                <button type="button" @click="show = !show" class="absolute inset-y-0 right-3 text-xs font-semibold text-slate-500" x-text="show ? 'Hide' : 'Show'"></button>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-600"> Keep me signed in
        </label>
        <button type="submit" class="btn btn-primary btn-lg w-full">Sign in</button>
    </form>
@endsection
