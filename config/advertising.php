<?php

/*
|--------------------------------------------------------------------------
| Client advertising (app/Domains/Advertising)
|--------------------------------------------------------------------------
|
| What a business books on /advertise. The packages and their prices are rows
| in `ad_packages`, edited in the admin (Sales, Advert packages); the audience
| figures and payment details are under Sales, Advertise page. Only the things
| that are the same for every package live here.
|
*/

return [
    // Paynow settles in USD (see config/services.php).
    'currency' => 'USD',

    // Where "a new advert was booked / paid" emails go. Falls back to the
    // address CV orders are reported to, then to the site's contact address.
    'notify_email' => env('ADVERTISING_NOTIFY_EMAIL', env('CV_ORDER_NOTIFY_EMAIL')),

    // The time zone the day-by-day figures and run dates are shown in: a day
    // is a day where the readers are, whatever zone the server keeps.
    'timezone' => env('ADVERTISING_TIMEZONE', 'Africa/Harare'),

    // Artwork: the largest file a client may upload, in kilobytes.
    'max_upload_kb' => (int) env('ADVERTISING_MAX_UPLOAD_KB', 1024),

    // How far ahead a start date can be booked, in days.
    'max_lead_days' => 90,

    // The folder on the public disk the artwork is kept in. Its name stays
    // clear of "ad" and "banner" on purpose: ad blockers hide files by those
    // words, and a client's artwork must load for everyone.
    'upload_folder' => 'partners',
];
