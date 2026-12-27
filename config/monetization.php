<?php

/*
|--------------------------------------------------------------------------
| Stream D - Monetization pricing & durations
|--------------------------------------------------------------------------
|
| A NEW config file owned by Stream D (does not touch shared config). Prices are
| integer MINOR units in `currency` (docs/API.md §2). Admins read these via
| GET /api/monetization/pricing; a persistent, editable price book is a future
| enhancement (would need its own owned table).
|
*/

return [
    'currency' => env('MONETIZATION_CURRENCY', 'USD'),

    // Days a paid promotion / access grant stays live once activated.
    'durations' => [
        'featured_days' => 30,
        'sponsored_days' => 14,
        'contact_access_days' => 30,
    ],

    // Price book, in minor units of `currency`.
    'prices' => [
        'featured_placement' => 1000,   // $10.00
        'sponsored_placement' => 2500,  // $25.00
        'contact_access' => 500,        // $5.00
        'premium_template' => 300,      // $3.00
        'paid_posting' => 1500,         // $15.00
        'cv_writing' => 2000,           // $20.00
        'white_label' => 5000,          // $50.00
    ],

    // Paid CV-writing packages (minor units of USD; Paynow settles in USD).
    'cv_packages' => [
        'starter' => 1000,       // $10
        'professional' => 1900,  // $19
        'executive' => 2900,     // $29
    ],

    // Where "a CV order was paid" alerts go (blank = no admin email).
    'cv_order_notify_email' => env('CV_ORDER_NOTIFY_EMAIL'),

    // Credit costs (whole credits) when an employer pays with the credit ledger
    // instead of a fresh payment.
    'credit_costs' => [
        'featured_placement' => 10,
        'sponsored_placement' => 25,
        'contact_access' => 5,
        'paid_posting' => 15,
    ],
];
