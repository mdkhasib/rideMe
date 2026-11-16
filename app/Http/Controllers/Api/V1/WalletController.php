<?php

namespace App\Http\Controllers\Api\V1;

use App\Contracts\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\WalletTransaction;
use App\Services\PaymentService;
use App\Services\WalletService;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function show(Request $request, WalletService $wallets)
    {
        return ['data' => ['balance' => $wallets->balance($request->user()), 'currency' => 'BDT', 'unit' => 'paisa']];
    }

    public function transactions(Request $request)
    {
        return WalletTransaction::whereHas('wallet', fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest('id')->cursorPaginate(30);
    }

    public function topup(Request $request, PaymentService $payments)
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1000', 'max:5000000']]);
        $result = $payments->startTopup($request->user(), $data['amount']);

        return response()->json(['data' => [
            'payment_id' => $result['payment']->id,
            'status' => $result['payment']->status,
            'redirect_url' => $result['redirect_url'],
        ]], 201);
    }

    public function payouts(Request $request)
    {
        return ['data' => Payout::where('user_id', $request->user()->id)->latest()->get()];
    }

    public function requestPayout(Request $request, PaymentService $payments)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:10000'],
            'method' => ['required', 'in:bkash,nagad,bank'],
            'account' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(['data' => $payments->requestPayout($request->user(), $data['amount'], $data['method'], $data['account'])], 201);
    }

    /** Called by the payment provider. The signature is checked and a repeat call changes nothing. */
    public function webhook(Request $request, PaymentGateway $gateway, PaymentService $payments)
    {
        $event = $gateway->parseWebhook($request);
        abort_unless((bool) $event, 401, 'Invalid signature.');

        $payment = Payment::where('provider_ref', $event['provider_ref'])->first();
        abort_unless((bool) $payment, 404);

        $event['status'] === 'paid' ? $payments->markPaid($payment) : $payments->markFailed($payment);

        return ['ok' => true];
    }
}
