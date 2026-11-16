@extends('layouts.app')
@section('title', 'Notifications')
@section('content')
    <div class="card max-w-3xl p-0 sm:p-0">
        <ul class="divide-y divide-slate-100">
            @forelse ($notifications as $notification)
                <li class="flex gap-4 p-5 {{ $notification->read_at ? '' : 'bg-brand-50/50' }}">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-100 text-brand-700"><x-svg name="bell" /></span>
                    <div>
                        <p class="font-semibold text-slate-900">{{ $notification->data['title'] ?? 'Update' }}</p>
                        <p class="text-sm text-slate-600">{{ $notification->data['body'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-slate-400">{{ $notification->created_at->diffForHumans() }}</p>
                    </div>
                </li>
            @empty
                <li class="p-10 text-center text-sm text-slate-500">Nothing here yet.</li>
            @endforelse
        </ul>
    </div>
@endsection
