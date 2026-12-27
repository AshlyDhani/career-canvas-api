<?php

namespace App\Domains\Employer\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

/** A logo/flyer URL must be one we issued from the employer upload endpoint, not an arbitrary link. */
class OwnUpload implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $prefix = Storage::disk('public')->url('employers/');

        if (! is_string($value) || ! str_starts_with($value, $prefix) || str_contains($value, '..')) {
            $fail('Upload the file again.');
        }
    }
}
