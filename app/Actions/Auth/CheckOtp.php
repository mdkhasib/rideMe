<?php

namespace App\Actions\Auth;

use App\Models\OtpCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CheckOtp
{
    /**
     * Use up the phone's current login code if it matches.
     * Gives the same error whether there is no code, it expired, or it is wrong.
     *
     * @throws ValidationException
     */
    public function handle(string $phone, string $code): void
    {
        $otp = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', OtpCode::PURPOSE_LOGIN)
            ->usable()
            ->latest('id')
            ->first();

        if (! $otp) {
            $this->invalid();
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->attempts++;
            if ($otp->attempts >= (int) config('rideme.otp.max_attempts')) {
                $otp->consumed_at = now();
            }
            $otp->save();

            $this->invalid();
        }

        $otp->consume();
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages([
            'code' => __('The code is invalid or has expired.'),
        ]);
    }
}
