<?php

namespace App\Domains\Employer\Http\Requests\Concerns;

use App\Support\SafeHtml;

/**
 * Runs an employer-submitted job body through the same allow-list every scraped
 * body goes through.
 *
 * A job description is rendered as markup, not escaped text - that is what makes
 * a posting readable, and aggregated listings already rely on it. That leaves
 * exactly one safe place to decide which markup survives, and it is here, before
 * the value is stored: the employer body reaches the public embed API and any
 * page that renders a posting, so treating it as trusted would be stored XSS the
 * first time one is displayed.
 *
 * Sanitizing BEFORE validation is deliberate - `max:20000` should measure what we
 * are about to store, not what was posted, and a body that is nothing but markup
 * collapses to an empty string that `required` then rejects on its own.
 */
trait SanitizesJobBody
{
    protected function prepareForValidation(): void
    {
        $description = $this->input('description');

        // Only touch a string that is actually present: `sometimes` on update
        // means an absent key must stay absent, not become ''.
        if (is_string($description)) {
            $this->merge(['description' => SafeHtml::clean($description)]);
        }
    }
}
