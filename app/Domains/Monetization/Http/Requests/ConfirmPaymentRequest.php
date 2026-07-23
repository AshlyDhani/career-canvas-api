<?php

namespace App\Domains\Monetization\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Admin confirming (or rejecting) a manual payment. */
class ConfirmPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
