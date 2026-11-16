@extends('layouts.app')
@section('title', 'Profile')
@section('content')
    @php $user = auth()->user(); @endphp
    <form method="POST" action="{{ route('app.account.update') }}" class="card max-w-2xl space-y-5">
        @csrf @method('PATCH')
        <div class="grid gap-5 sm:grid-cols-2">
            <div><label class="label" for="name">Full name</label><input id="name" name="name" value="{{ old('name', $user->name) }}" class="input" required></div>
            <div><label class="label">Mobile number</label><input value="{{ $user->phone }}" class="input bg-slate-50" disabled></div>
            <div><label class="label" for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="input"></div>
            <div><label class="label" for="gender">Gender</label><select id="gender" name="gender" class="input">@foreach (['male' => 'Male', 'female' => 'Female', 'other' => 'Other'] as $value => $label) <option value="{{ $value }}" @selected(old('gender', $user->gender) === $value)>{{ $label }}</option> @endforeach</select></div>
        </div>
        <div class="border-t border-slate-100 pt-5">
            <h2 class="card-title">Emergency contact</h2>
            <p class="text-sm text-slate-600">Texted with your location when you press the SOS button.</p>
            <div class="mt-4 grid gap-5 sm:grid-cols-2">
                <div><label class="label" for="ecn">Name</label><input id="ecn" name="emergency_contact_name" value="{{ old('emergency_contact_name', $user->emergency_contact_name) }}" class="input"></div>
                <div><label class="label" for="ecp">Mobile number</label><input id="ecp" name="emergency_contact_phone" value="{{ old('emergency_contact_phone', $user->emergency_contact_phone) }}" placeholder="01XXXXXXXXX" class="input"></div>
            </div>
        </div>
        <button class="btn btn-primary">Save profile</button>
    </form>
@endsection
