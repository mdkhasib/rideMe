@props(['stops', 'departure' => null, 'from' => null, 'to' => null])
{{-- Vertical timeline of a route's stops. $stops are RouteStop models with pickupPoint loaded. --}}
<ol class="relative space-y-4 border-l-2 border-dashed border-slate-200 pl-6">
    @foreach ($stops as $stop)
        @php $mine = in_array($stop->id, [$from, $to], true); @endphp
        <li class="relative">
            <span class="absolute -left-[33px] flex h-6 w-6 items-center justify-center rounded-full border-2 border-white text-[10px] font-bold text-white {{ $mine ? 'bg-accent-500' : ($loop->first || $loop->last ? 'bg-brand-600' : 'bg-slate-700') }}">{{ chr(64 + $loop->iteration) }}</span>
            <div class="flex items-baseline justify-between gap-3">
                <span class="text-sm font-medium text-slate-900">{{ $stop->pickupPoint->name }}
                    @if ($stop->id === $from) <span class="badge badge-amber ml-1">you get on</span> @endif
                    @if ($stop->id === $to) <span class="badge badge-amber ml-1">you get off</span> @endif
                </span>
                @if ($departure)
                    <span class="shrink-0 text-sm tabular-nums text-slate-500">{{ $departure->copy()->addMinutes($stop->offset_minutes)->format('g:i A') }}</span>
                @else
                    <span class="shrink-0 text-xs text-slate-500">+{{ $stop->offset_minutes }} min</span>
                @endif
            </div>
        </li>
    @endforeach
</ol>
