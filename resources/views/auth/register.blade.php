@extends('layouts.auth')
@section('title', 'Create your account')
@section('aside-title', 'Join as a passenger, a driver or an owner.')
@section('content')
    @php
        $types = [
            'passenger' => ['users', 'Passenger', 'Book seats, plans and rentals'],
            'driver' => ['car', 'Driver', 'Post routes with your own vehicle, or drive for a fleet'],
            'fleet_owner' => ['bus', 'Fleet owner', 'Run cars or buses with hired drivers'],
            'rental_owner' => ['key', 'Rental owner', 'Rent out a car, bike or cycle'],
        ];
    @endphp
    <h1 class="text-2xl font-semibold">Create your account</h1>
    <p class="mt-2 text-sm text-slate-600">Already registered? <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:underline">Sign in</a></p>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5" x-data="{ type: '{{ old('account_type', $selected) }}' }">
        @csrf
        <fieldset>
            <legend class="label">I want to join as</legend>
            <div class="grid grid-cols-2 gap-3">
                @foreach ($types as $value => [$icon, $label, $hint])
                    <label class="cursor-pointer rounded-xl border p-3 transition" :class="type === '{{ $value }}' ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-500/20' : 'border-slate-200 bg-white hover:border-slate-300'">
                        <input type="radio" name="account_type" value="{{ $value }}" x-model="type" class="sr-only">
                        <span class="flex items-center gap-2 text-sm font-semibold text-slate-900"><x-svg :name="$icon" class="h-4 w-4 text-brand-600" /> {{ $label }}</span>
                        <span class="mt-1 block text-xs text-slate-500">{{ $hint }}</span>
                    </label>
                @endforeach
            </div>
            <p class="help" x-show="type !== 'passenger'" x-cloak>After confirming your number you will upload your documents. You can also book rides with the same account.</p>
        </fieldset>

        <div>
            <label for="name" class="label">Full name</label>
            <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" class="input" required>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="phone" class="label">Mobile number</label>
                <input id="phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" placeholder="01XXXXXXXXX" autocomplete="tel" class="input" required>
            </div>
            <div>
                <label for="gender" class="label">Gender</label>
                <select id="gender" name="gender" class="input" required>
                    <option value="" disabled @selected(! old('gender'))>Choose</option>
                    @foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('gender') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label for="password" class="label">Password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" class="input" required minlength="8">
                <p class="help">At least 8 characters.</p>
            </div>
            <div>
                <label for="password_confirmation" class="label">Repeat password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="input" required>
            </div>
        </div>
        <label class="flex items-start gap-2 text-sm text-slate-600">
            <input type="checkbox" name="terms" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600" required>
            <span>I agree to RideMe's terms of use and to my documents being checked for verification.</span>
        </label>
        <button type="submit" class="btn btn-primary btn-lg w-full">Create account</button>
    </form>
@endsection
