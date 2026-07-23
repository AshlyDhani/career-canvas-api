<?php

namespace App\Domains\Shared\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            // Optional label for the issued token (e.g. device name).
            'device_name' => ['sometimes', 'string', 'max:255'],
        ];
    }
}
