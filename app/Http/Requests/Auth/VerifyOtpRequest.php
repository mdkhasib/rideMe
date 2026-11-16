<?php

namespace App\Http\Requests\Auth;

class VerifyOtpRequest extends RequestOtpRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'code' => ['required', 'string', 'digits:'.config('rideme.otp.length')],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
