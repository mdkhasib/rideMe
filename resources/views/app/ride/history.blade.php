@extends('layouts.app')
@section('title', 'Ride history')
@section('content')
    <div class="card overflow-x-auto p-0 sm:p-0">
        <table class="table">
            <thead><tr><th>When</th><th>Ride</th><th>Driver</th><th>Fare</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse ($rides as $ride)
                    <tr>
                        <td class="whitespace-nowrap">{{ $ride->created_at->format('D j M · g:i A') }}</td>
                        <td class="font-medium text-slate-900">{{ $ride->pickup_label ?: 'Pinned location' }} → {{ $ride->dropoff_label ?: 'Pinned location' }}<span class="block text-xs font-normal text-slate-500">{{ $ride->category->name }} · {{ $ride->distance_km }} km</span></td>
                        <td>{{ $ride->driver?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap">@taka($ride->fare_final ?? $ride->fare_estimate)</td>
                        <td><x-status :value="$ride->status" /></td>
                        <td class="text-right"><a href="{{ route('app.ride.show', $ride) }}" class="font-semibold text-brand-700">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">No on-demand rides yet. <a href="{{ route('app.ride') }}" class="font-semibold text-brand-700">Book one now</a></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rides->links() }}</div>
@endsection
