<?php

namespace App\Domains\Employer\Rules;

use App\Domains\Jobs\Support\CategoryTaxonomy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A job category must be one of the fixed categories. Slugs, names and the
 * labels older forms offered ("Information Technology") are all accepted; the
 * JobPost model stores the taxonomy name.
 */
class TaxonomyCategory implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || CategoryTaxonomy::resolve($value) === null) {
            $fail('Choose one of the listed job categories.');
        }
    }
}
