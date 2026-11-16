<?php

namespace App\Services\Sms;

use App\Contracts\SmsGateway;
use Illuminate\Support\Facades\Log;

/** Writes messages to the log instead of sending them. For local development and tests. */
class LogSmsGateway implements SmsGateway
{
    public function send(string $phone, string $message): void
    {
        Log::info('[sms] to '.$phone.': '.$message);
    }
}
