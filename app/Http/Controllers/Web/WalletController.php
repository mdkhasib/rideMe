<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\WalletTransaction;
use App\Services\PaymentService;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WalletController extends Controller
{
    public function index(Request $request, WalletService $wallets): View
    {
        $user = $request->user();

        return view('app.wallet', [
            'balance' => $wallets->balance($user),
            'transactions' => WalletTransaction::whereHas('wallet', fn ($q) => $q->where('user_id', $user->id))->latest('id')->paginate(20),
            'payouts' => Payout::where('user_id', $user->id)->latest()->limit(10)->get(),
        ]);
    }

    public function topup(Request $request, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:10', 'max:50000']]);
        $result = $payments->startTopup($request->user(), (int) round($data['amount'] * 100));

        return $result['payment']->status === 'paid'
            ? back()->with('success', __('Money added to your wallet.'))
            : back()->with('success', __('Payment started. Your wallet is credited as soon as the payment provider confirms it.'));
    }

    public function payout(Request $request, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:100'],
            'method' => ['required', 'in:bkash,nagad,bank'],
            'account' => ['required', 'string', 'max:100'],
        ]);

        $payments->requestPayout($request->user(), (int) round($data['amount'] * 100), $data['method'], $data['account']);

        return back()->with('success', __('Payout requested. We will send it after review.'));
    }
}
