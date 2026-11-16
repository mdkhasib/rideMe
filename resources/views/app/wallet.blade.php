@extends('layouts.app')
@section('title', 'Wallet')
@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="relative overflow-hidden rounded-3xl bg-brand-900 p-6 text-white">
            <div class="hero-grid absolute inset-0"></div>
            <p class="relative text-sm text-brand-200">Available balance</p>
            <p class="relative mt-2 text-4xl font-semibold text-white">@taka($balance)</p>
            <p class="relative mt-6 text-xs text-brand-200/80">Use it for seats, plans and rentals. Refunds and earnings arrive here.</p>
        </div>
        <form method="POST" action="{{ route('app.wallet.topup') }}" class="card space-y-3" x-data="{ amount: 500 }">
            @csrf
            <h2 class="card-title">Add money</h2>
            <input type="number" name="amount" x-model.number="amount" min="10" max="50000" class="input" required>
            <div class="flex flex-wrap gap-2">@foreach ([200, 500, 1000, 2000] as $preset) <button type="button" class="btn btn-outline btn-sm" @click="amount = {{ $preset }}">৳{{ number_format($preset) }}</button> @endforeach</div>
            <button class="btn btn-primary w-full">Add money</button>
        </form>
        <form method="POST" action="{{ route('app.wallet.payout') }}" class="card space-y-3">
            @csrf
            <h2 class="card-title">Withdraw</h2>
            <div class="grid grid-cols-2 gap-3">
                <input type="number" name="amount" min="100" placeholder="Amount ৳" class="input" required>
                <select name="method" class="input"><option value="bkash">bKash</option><option value="nagad">Nagad</option><option value="bank">Bank</option></select>
            </div>
            <input name="account" placeholder="Account number" class="input" required>
            <button class="btn btn-outline w-full">Request payout</button>
        </form>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
        <div class="card overflow-x-auto p-0 sm:p-0">
            <h2 class="card-title px-5 pt-5">Transactions</h2>
            <table class="table mt-3">
                <thead><tr><th>Date</th><th>What</th><th class="text-right">Amount</th><th class="text-right">Balance</th></tr></thead>
                <tbody>
                    @forelse ($transactions as $transaction)
                        <tr>
                            <td class="whitespace-nowrap text-slate-500">{{ $transaction->created_at->format('j M, g:i A') }}</td>
                            <td><span class="font-medium capitalize text-slate-900">{{ str_replace('_', ' ', $transaction->type) }}</span><span class="block text-xs text-slate-500">{{ $transaction->description }}</span></td>
                            <td class="whitespace-nowrap text-right font-semibold {{ $transaction->amount < 0 ? 'text-red-600' : 'text-brand-700' }}">{{ $transaction->amount < 0 ? '−' : '+' }}@taka(abs($transaction->amount))</td>
                            <td class="whitespace-nowrap text-right">@taka($transaction->balance_after)</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-slate-500">No transactions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="p-4">{{ $transactions->links() }}</div>
        </div>
        <div class="card self-start">
            <h2 class="card-title">Payout requests</h2>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @forelse ($payouts as $payout)
                    <li class="flex items-center justify-between py-2.5"><span>@taka($payout->amount) to {{ $payout->method }}<span class="block text-xs text-slate-500">{{ $payout->created_at->format('j M Y') }}</span></span><x-status :value="$payout->status" /></li>
                @empty
                    <li class="py-2.5 text-slate-500">None yet.</li>
                @endforelse
            </ul>
        </div>
    </div>
@endsection
