@props(['light' => false])
<a href="{{ route('home') }}" class="flex items-center gap-2.5">
    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-600 text-white shadow-sm shadow-brand-600/40">
        <x-svg name="route" class="h-5 w-5" />
    </span>
    <span class="text-xl font-semibold tracking-tight {{ $light ? 'text-white' : 'text-slate-900' }}">Ride<span class="text-brand-500">Me</span></span>
</a>
