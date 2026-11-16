<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Stand-in payment provider for development and tests. It behaves like a real one:
 * payments stay pending until a signed webhook arrives.
 */
class FakePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function initiate(Payment $payment): ?string
    {
        return url('/pay/fake/'.$payment->provider_ref);
    }

    public function parseWebhook(Request $request): ?array
    {
        $expected = static::sign($request->getContent());

        if (! hash_equals($expected, (string) $request->header('X-Signature'))) {
            return null;
        }

        return ['provider_ref' => (string) $request->input('provider_ref'), 'status' => (string) $request->input('status')];
    }

    public static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, (string) config('rideme.payments.webhook_secret'));
    }
}
