<?php

namespace App\Contracts;

use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function name(): string;

    /** Start a payment with the provider and return the page the customer pays on. */
    public function initiate(Payment $payment): ?string;

    /**
     * Check a webhook call is genuine and read it.
     *
     * @return array{provider_ref: string, status: string}|null null when the signature is wrong
     */
    public function parseWebhook(Request $request): ?array;
}
