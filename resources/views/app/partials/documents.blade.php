<ul class="mt-3 space-y-1.5 text-sm">
    @foreach ($documents as $document)
        <li class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2">
            <span class="font-medium text-slate-800">{{ $docLabel($document->type) }} @if ($document->expires_on) <span class="text-xs font-normal text-slate-500">expires {{ $document->expires_on->format('j M Y') }}</span> @endif</span>
            <span class="flex items-center gap-2">@if ($document->rejection_reason) <span class="text-xs text-red-600">{{ $document->rejection_reason }}</span> @endif <x-status :value="$document->status" /></span>
        </li>
    @endforeach
</ul>
<form method="POST" action="{{ route('app.verification.documents') }}" enctype="multipart/form-data" class="mt-3 grid gap-2 sm:grid-cols-[auto_1fr_auto] sm:items-center">
    @csrf
    <input type="hidden" name="for" value="{{ $for }}">
    @foreach ($extra as $name => $value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endforeach
    <select name="type" class="input" aria-label="Document type">@foreach ($types as $type) <option value="{{ $type }}">{{ $docLabel($type) }}</option> @endforeach</select>
    <input type="file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="input" required aria-label="File">
    <button class="btn btn-outline btn-sm">Upload</button>
</form>
