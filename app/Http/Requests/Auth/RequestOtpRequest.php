<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class RequestOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Keep the raw value when it is not a valid number so the regex rule below rejects it.
        $this->merge(['phone' => PhoneNumber::normalize($this->input('phone')) ?? $this->input('phone')]);
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/^\+8801[3-9]\d{8}$/'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => __('Enter a valid Bangladeshi mobile number.')];
    }
}
