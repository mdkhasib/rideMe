@extends('layouts.auth')
@section('title', 'Confirm your number')
@section('content')
    <h1 class="text-2xl font-semibold">Confirm your number</h1>
    <p class="mt-2 text-sm text-slate-600">Enter the 6-digit code we sent to <strong class="text-slate-900">{{ auth()->user()->phone }}</strong>.</p>

    <form method="POST" action="{{ route('verify.check') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="code" class="label">Verification code</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" class="input text-center font-mono text-2xl tracking-[0.5em]" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-full">Confirm</button>
    </form>

    <div class="mt-6 flex items-center justify-between text-sm">
        <form method="POST" action="{{ route('verify.resend') }}">@csrf <button class="font-semibold text-brand-700 hover:underline">Send a new code</button></form>
        <form method="POST" action="{{ route('logout') }}">@csrf <button class="text-slate-500 hover:underline">Sign out</button></form>
    </div>
@endsection
