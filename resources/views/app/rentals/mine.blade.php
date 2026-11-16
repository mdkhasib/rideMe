@extends('layouts.app')
@section('title', $title)
@section('content')
    @forelse ($bookings as $booking)
        @php
            $me = auth()->id();
            $rated = $booking->ratings->contains('from_user_id', $me);
            $contact = in_array($booking->status, ['accepted', 'active', 'returned'], true);
            $other = $asOwner ? $booking->user : $booking->listing->owner;
        @endphp
        <div class="card mb-5" x-data="{ panel: null }">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2"><x-status :value="$booking->status" /><span class="badge badge-gray">{{ str_replace('_', ' ', $booking->mode) }}</span></div>
                    <h2 class="mt-2 text-lg font-semibold">{{ $booking->listing->vehicle->model }} <span class="text-sm font-normal text-slate-500">{{ $booking->listing->vehicle->plate }}</span></h2>
                    <p class="text-sm text-slate-600">{{ $booking->starts_at->format('D j M, g:i A') }} → {{ $booking->ends_at->format('D j M, g:i A') }}</p>
                    <p class="mt-1 text-sm text-slate-600">{{ $asOwner ? 'Renter' : 'Owner' }}: <strong class="text-slate-900">{{ $other->name }}</strong>@if ($contact) · <a class="font-semibold text-brand-700" href="tel:{{ $other->phone }}">{{ $other->phone }}</a> @endif</p>
                </div>
                <dl class="text-right text-sm">
                    <div><dt class="inline text-slate-500">Rent</dt> <dd class="inline font-semibold text-slate-900">@taka($booking->price)</dd></div>
                    <div><dt class="inline text-slate-500">Deposit</dt> <dd class="inline font-semibold text-slate-900">@taka($booking->deposit)</dd></div>
                    @if ($booking->late_fee) <div><dt class="inline text-slate-500">Late fee</dt> <dd class="inline font-semibold text-red-600">@taka($booking->late_fee)</dd></div> @endif
                    @if ($booking->damage_deduction) <div><dt class="inline text-slate-500">Damage</dt> <dd class="inline font-semibold text-red-600">@taka($booking->damage_deduction)</dd></div> @endif
                </dl>
            </div>

            @if ($booking->damageClaim)
                <p class="mt-3 rounded-xl bg-amber-50 px-4 py-2 text-sm text-amber-900">Damage claim of @taka($booking->damageClaim->amount_claimed): {{ $booking->damageClaim->description }} — <strong>{{ $booking->damageClaim->status }}</strong></p>
            @endif

            <div class="mt-4 flex flex-wrap gap-2">
                @php $act = fn (string $action) => route('app.rentals.act', [$booking, $action]); @endphp
                @if ($asOwner)
                    @if ($booking->status === 'requested')
                        <form method="POST" action="{{ $act('accept') }}">@csrf <button class="btn btn-primary btn-sm">Accept</button></form>
                        <form method="POST" action="{{ $act('reject') }}">@csrf <button class="btn btn-outline btn-sm">Decline</button></form>
                    @elseif ($booking->status === 'accepted')
                        <button type="button" class="btn btn-primary btn-sm" @click="panel = 'hand-over'">Hand over vehicle</button>
                    @elseif ($booking->status === 'active')
                        <button type="button" class="btn btn-primary btn-sm" @click="panel = 'take-back'">Take vehicle back</button>
                    @elseif ($booking->status === 'returned' && ! $booking->damageClaim)
                        <form method="POST" action="{{ $act('close') }}">@csrf <button class="btn btn-primary btn-sm">No damage — settle</button></form>
                        <button type="button" class="btn btn-outline btn-sm" @click="panel = 'claim'">Report damage</button>
                    @endif
                @elseif (in_array($booking->status, ['requested', 'accepted'], true))
                    <form method="POST" action="{{ $act('cancel') }}" onsubmit="return confirm('Cancel this rental?')">@csrf <button class="btn btn-ghost btn-sm text-red-600">Cancel rental</button></form>
                @endif
                @if ($booking->status === 'closed' && ! $rated)
                    <button type="button" class="btn btn-outline btn-sm" @click="panel = 'rate'">Rate {{ $asOwner ? 'renter' : 'owner' }}</button>
                @endif
            </div>

            @foreach (['hand-over' => 'Record the vehicle’s condition at handover', 'take-back' => 'Record the vehicle’s condition at return'] as $action => $heading)
                <form x-show="panel === '{{ $action }}'" x-cloak method="POST" action="{{ $act($action) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-3">
                    @csrf
                    <p class="text-sm font-semibold text-slate-900 sm:col-span-3">{{ $heading }}</p>
                    <div><label class="label text-xs">Odometer (km)</label><input type="number" name="odometer_km" min="0" class="input"></div>
                    <div><label class="label text-xs">Fuel (%)</label><input type="number" name="fuel_percent" min="0" max="100" class="input"></div>
                    <div><label class="label text-xs">Photos</label><input type="file" name="photos[]" accept="image/*" multiple class="input"></div>
                    <div class="sm:col-span-3"><label class="label text-xs">Notes</label><textarea name="notes" rows="2" class="input"></textarea></div>
                    <button class="btn btn-primary btn-sm w-fit">Save</button>
                </form>
            @endforeach
            <form x-show="panel === 'claim'" x-cloak method="POST" action="{{ $act('claim') }}" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4">
                @csrf
                <div><label class="label text-xs">Amount claimed ৳ (up to the remaining deposit)</label><input type="number" name="amount_claimed" min="1" step="1" class="input w-48" required></div>
                <div><label class="label text-xs">What was damaged?</label><textarea name="description" rows="2" class="input" required></textarea></div>
                <button class="btn btn-primary btn-sm w-fit">Send claim for review</button>
            </form>
            <form x-show="panel === 'rate'" x-cloak method="POST" action="{{ $act('rate') }}" class="mt-4 flex flex-wrap items-end gap-3 rounded-xl bg-slate-50 p-4">
                @csrf
                <div><label class="label text-xs">Stars</label><select name="stars" class="input w-24">@for ($i = 5; $i >= 1; $i--) <option>{{ $i }}</option> @endfor</select></div>
                <div class="flex-1"><label class="label text-xs">Comment</label><input name="comment" class="input"></div>
                <button class="btn btn-primary btn-sm">Send rating</button>
            </form>
        </div>
    @empty
        <div class="card text-center">
            <p class="font-semibold text-slate-900">{{ $asOwner ? 'No rental requests yet' : 'You have not rented anything yet' }}</p>
            @unless ($asOwner) <a href="{{ route('app.rentals.search') }}" class="btn btn-primary btn-sm mt-4">Browse vehicles</a> @endunless
        </div>
    @endforelse
@endsection
