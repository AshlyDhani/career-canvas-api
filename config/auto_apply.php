<?php

/*
| Auto apply: applications written and sent for a job seeker from their own
| CV and cover letter templates (app/Domains/AutoApply, docs/AUTO_APPLY.md).
|
| Nothing runs without ANTHROPIC_API_KEY (the writer) and a way to turn the
| templates into PDFs: a Chrome or Chromium program on the server
| (AUTO_APPLY_CHROME) or a Gotenberg service (AUTO_APPLY_GOTENBERG_URL).
*/

return [
    // The scheduler and the portal screens are off until this is true.
    'enabled' => (bool) env('AUTO_APPLY_ENABLED', false),

    // true: any job seeker may switch it on. false: an admin allows each person.
    'open' => (bool) env('AUTO_APPLY_OPEN', false),

    'api_key' => env('ANTHROPIC_API_KEY'),
    'model' => env('AUTO_APPLY_MODEL', 'claude-opus-5-5'),
    'effort' => env('AUTO_APPLY_EFFORT', 'high'),

    'pdf' => [
        // chrome, gotenberg, or empty to choose by what is configured below.
        'driver' => env('AUTO_APPLY_PDF_DRIVER'),
        'chrome' => env('AUTO_APPLY_CHROME'),
        'gotenberg_url' => env('AUTO_APPLY_GOTENBERG_URL'),
        'timeout' => (int) env('AUTO_APPLY_PDF_TIMEOUT', 60),
    ],

    // The mailbox applications leave from (the site's own when empty). Replies go to the person.
    'from_address' => env('AUTO_APPLY_FROM'),

    // Days the PDFs of an application are kept. The record of it stays.
    'keep_days' => (int) env('AUTO_APPLY_KEEP_DAYS', 120),

    // Adverts read in one run, over everybody: one advert can take a few minutes to
    // write, and a run should end before the next one starts.
    'per_run' => (int) env('AUTO_APPLY_PER_RUN', 3),

    // The most applications a person may set per day.
    'max_daily_limit' => (int) env('AUTO_APPLY_MAX_DAILY', 10),

    // The cover letter, the CV and the chosen documents together may not pass this many megabytes.
    'max_attachment_mb' => (int) env('AUTO_APPLY_MAX_ATTACH_MB', 15),

    // A template larger than this is refused (kilobytes of HTML).
    'max_template_kb' => 600,
];
