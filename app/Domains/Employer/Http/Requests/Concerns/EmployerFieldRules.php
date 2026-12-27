<?php

namespace App\Domains\Employer\Http\Requests\Concerns;

use App\Domains\Employer\Rules\OwnUpload;
use Closure;
use Illuminate\Validation\Rule;

/** Shared validation for company/contact fields, so create and update cannot drift. */
trait EmployerFieldRules
{
    /** @return array<string, array<int, mixed>> */
    protected function companyFieldRules(): array
    {
        return [
            'website' => ['nullable', 'url:http,https', 'max:255', $this->hostHasTld(...)],
            'country' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', Rule::in(config('employer.industries'))],
            'size' => ['nullable', Rule::in(config('employer.sizes'))],
            'contact_email' => ['nullable', 'email:rfc', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:30', $this->phoneLooksValid(...)],
            'logo_url' => ['nullable', 'url', 'max:1000', new OwnUpload],
        ];
    }

    /** "https://localhost" or "https://foo" are not company websites. */
    protected function hostHasTld(string $attribute, mixed $value, Closure $fail): void
    {
        $host = parse_url((string) $value, PHP_URL_HOST) ?: '';

        if (! preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/i', $host)) {
            $fail('Enter a real website address, e.g. https://example.co.zw');
        }
    }

    /** International format: optional +, 7 to 15 digits, common separators allowed. */
    protected function phoneLooksValid(string $attribute, mixed $value, Closure $fail): void
    {
        $value = (string) $value;
        $digits = preg_replace('/\D/', '', $value) ?? '';

        if (! preg_match('/^\+?[0-9\s\-().]+$/', $value) || strlen($digits) < 7 || strlen($digits) > 15) {
            $fail('Enter a valid phone number, e.g. +263 77 123 4567');
        }
    }
}
