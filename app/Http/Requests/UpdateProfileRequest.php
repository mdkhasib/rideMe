<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('emergency_contact_phone')) {
            $this->merge([
                'emergency_contact_phone' => PhoneNumber::normalize($this->input('emergency_contact_phone'))
                    ?? $this->input('emergency_contact_phone'),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other'])],
            'locale' => ['sometimes', Rule::in(['bn', 'en'])],
            'emergency_contact_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'emergency_contact_phone' => ['sometimes', 'nullable', 'regex:/^\+8801[3-9]\d{8}$/'],
        ];
    }
}
