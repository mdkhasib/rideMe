<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Payout;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    public function __construct(private PaymentGateway $gateway, private WalletService $wallets) {}

    /** @return array{payment: Payment, redirect_url: ?string} */
    public function startTopup(User $user, int $amount): array
    {
        $payment = Payment::create([
            'user_id' => $user->id, 'amount' => $amount, 'provider' => $this->gateway->name(),
            'provider_ref' => (string) Str::uuid(), 'purpose' => 'topup',
        ]);

        $redirect = $this->gateway->initiate($payment);

        // Sandbox convenience: money arrives at once. Never in production.
        if (config('rideme.payments.auto_capture') && ! app()->isProduction()) {
            $this->markPaid($payment);
        }

        return ['payment' => $payment->refresh(), 'redirect_url' => $redirect];
    }

    /** Safe to call twice: a payment is credited once. */
    public function markPaid(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status === 'paid') {
                return $payment;
            }

            $payment->update(['status' => 'paid', 'paid_at' => now()]);
            $this->wallets->credit($payment->user, $payment->amount, 'topup', $payment, 'Wallet top-up');

            return $payment;
        });
    }

    public function markFailed(Payment $payment): void
    {
        if ($payment->status === 'pending') {
            $payment->update(['status' => 'failed']);
        }
    }

    /** Earnings leave the wallet when the payout is requested, and return if it is rejected. */
    public function requestPayout(User $user, int $amount, string $method, string $account): Payout
    {
        return DB::transaction(function () use ($user, $amount, $method, $account) {
            $payout = Payout::create(['user_id' => $user->id, 'amount' => $amount, 'method' => $method, 'account' => $account]);
            $this->wallets->debit($user, $amount, 'payout', $payout, 'Payout requested');

            return $payout;
        });
    }

    public function processPayout(Payout $payout, ?Admin $admin, bool $paid): Payout
    {
        Fail::unless($payout->status === 'requested', 'payout', 'This payout was already processed.');

        return DB::transaction(function () use ($payout, $admin, $paid) {
            $payout->update(['status' => $paid ? 'paid' : 'rejected', 'processed_by_admin_id' => $admin?->id, 'processed_at' => now()]);
            if (! $paid) {
                $this->wallets->credit($payout->user, $payout->amount, 'payout_reversal', $payout, 'Payout rejected');
            }
            AuditLog::record($admin, 'payout.'.$payout->status, $payout);
            Notifier::send($payout->user, 'payout.'.$payout->status, 'Payout '.$payout->status, 'Your payout request was '.$payout->status.'.');

            return $payout;
        });
    }
}
