@if (session('success'))
    <div x-data="{ open: true }" x-show="open" x-transition class="mb-5 flex items-start justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50 px-4 py-3 text-sm font-medium text-brand-800" role="status">
        <span class="flex items-start gap-2"><x-svg name="check" class="mt-0.5 h-4 w-4 shrink-0" /> {{ session('success') }}</span>
        <button type="button" @click="open = false" class="text-brand-700" aria-label="Dismiss"><x-svg name="x" class="h-4 w-4" /></button>
    </div>
@endif
@if (session('dev_code'))
    <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <strong>Development mode:</strong> no SMS provider is connected, so your code is shown here: <span class="font-mono text-base font-bold tracking-widest">{{ session('dev_code') }}</span>
    </div>
@endif
@if (session('share_url'))
    <div class="mb-5 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        Send this link to family so they can follow your trip:
        <a href="{{ session('share_url') }}" class="block break-all font-medium underline" target="_blank" rel="noopener">{{ session('share_url') }}</a>
    </div>
@endif
@if ($errors->any())
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
        <ul class="space-y-1">
            @foreach ($errors->all() as $message)
                <li class="flex items-start gap-2"><x-svg name="alert" class="mt-0.5 h-4 w-4 shrink-0" /> {{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
