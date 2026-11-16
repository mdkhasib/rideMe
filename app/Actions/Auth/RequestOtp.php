<?php

namespace App\Actions\Auth;

use App\Jobs\SendSms;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RequestOtp
{
    /**
     * Create a login code for the phone and queue the SMS.
     * Returns the plain code so the caller can expose it in non-production environments.
     */
    public function handle(string $phone, ?string $ip = null): string
    {
        $this->enforceLimits($phone);

        // Only the newest code is valid.
        OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', OtpCode::PURPOSE_LOGIN)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $length = (int) config('rideme.otp.length');
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
        $ttl = (int) config('rideme.otp.ttl_minutes');

        OtpCode::create([
            'phone' => $phone,
            'purpose' => OtpCode::PURPOSE_LOGIN,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttl),
            'ip_address' => $ip,
        ]);

        SendSms::dispatch($phone, "Your RideME code is {$code}. It expires in {$ttl} minutes. Do not share it.");

        return $code;
    }

    private function enforceLimits(string $phone): void
    {
        $resendKey = 'otp-resend:'.$phone;
        $hourlyKey = 'otp-hourly:'.$phone;

        if (RateLimiter::tooManyAttempts($resendKey, 1)) {
            $this->tooMany(RateLimiter::availableIn($resendKey));
        }

        if (RateLimiter::tooManyAttempts($hourlyKey, (int) config('rideme.otp.max_per_hour'))) {
            $this->tooMany(RateLimiter::availableIn($hourlyKey));
        }

        RateLimiter::hit($resendKey, (int) config('rideme.otp.resend_seconds'));
        RateLimiter::hit($hourlyKey, 3600);
    }

    private function tooMany(int $seconds): never
    {
        throw ValidationException::withMessages([
            'phone' => __('Too many code requests. Try again in :seconds seconds.', ['seconds' => $seconds]),
        ])->status(429);
    }
}
