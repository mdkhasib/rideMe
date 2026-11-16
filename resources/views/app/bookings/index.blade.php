@extends('layouts.app')
@section('title', 'My bookings')
@section('content')
    <div class="card overflow-x-auto p-0 sm:p-0">
        <table class="table">
            <thead><tr><th>Trip</th><th>When</th><th>From → To</th><th>Seats</th><th>Fare</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($bookings as $booking)
                    <tr>
                        <td class="font-medium text-slate-900">{{ $booking->trip->routePlan->title }}<span class="block text-xs font-normal text-slate-500">{{ $booking->trip->routePlan->service_type }}{{ $booking->subscription_id ? ' · plan' : '' }}</span></td>
                        <td class="whitespace-nowrap">{{ $booking->trip->departure_at->format('D, j M · g:i A') }}</td>
                        <td>{{ $booking->fromStop->pickupPoint->name }} → {{ $booking->toStop->pickupPoint->name }}</td>
                        <td>{{ $booking->seats }}</td>
                        <td class="whitespace-nowrap">@taka($booking->fare_total)</td>
                        <td><x-status :value="$booking->status" /></td>
                        <td class="text-right"><a href="{{ route('app.bookings.show', $booking) }}" class="font-semibold text-brand-700">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">No bookings yet. <a href="{{ route('app.rides.search') }}" class="font-semibold text-brand-700">Find a ride</a></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $bookings->links() }}</div>
@endsection
