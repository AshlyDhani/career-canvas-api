<?php

/*
| Job flyers and automatic posting to social media (app/Domains/Social).
| Nothing is posted until a platform below has its credentials.
*/

return [
    // Master switch for the planner and the publisher.
    'enabled' => (bool) env('SOCIAL_ENABLED', true),

    'timezone' => env('SOCIAL_TIMEZONE', 'Africa/Harare'),

    // Posts go out between these hours, at least this many minutes apart.
    'window' => ['from' => '07:00', 'to' => '20:00', 'gap_minutes' => 90],

    // Listings from these sources are never reposted (their terms forbid redistribution).
    'excluded_sources' => ['Remotive', 'Remote OK'],

    // A job is only posted while its deadline is at least this many days away.
    'min_days_to_deadline' => 2,

    // Tag on every job link, so analytics can tell the flyers apart from other traffic.
    'utm_campaign' => 'job-flyers',

    'flyers' => [
        // Portrait feed size used by Facebook, Instagram and LinkedIn.
        'width' => 1080,
        'height' => 1350,
        'disk' => 'public',
        'directory' => 'social/flyers',
        // Templates rotated for local jobs. Remote and cruise jobs use their own.
        'rotation' => ['navy-bold', 'lime-split', 'clean-card'],

        // Flyers are drawn at this multiple of their size and scaled down, which
        // smooths curves and icons. 2 needs about 64 MB of memory; 1 is rougher but lighter.
        'supersample' => (int) env('SOCIAL_FLYER_SUPERSAMPLE', 2),

        // A job's own flyer (flyer_url) is used as it is when it is a real picture
        // of at least this size; anything else gets one of the templates.
        'original' => [
            'min_width' => 400,
            'min_height' => 400,
            'max_bytes' => 8 * 1024 * 1024,
        ],

        // Private disk where fetched company logos are kept between renders.
        'logo_cache_disk' => 'local',
    ],

    'platforms' => [
        'facebook' => [
            'page_id' => env('FACEBOOK_PAGE_ID'),
            'token' => env('FACEBOOK_PAGE_TOKEN'),
            'version' => env('FACEBOOK_API_VERSION', 'v23.0'),
            'daily_limit' => (int) env('FACEBOOK_DAILY_POSTS', 8),
            // rotate: one job per category, the category that has waited longest first.
            'pick' => 'rotate',
        ],
        'linkedin' => [
            'organization_id' => env('LINKEDIN_ORGANIZATION_ID'),
            'token' => env('LINKEDIN_ACCESS_TOKEN'),
            'version' => env('LINKEDIN_API_VERSION'),
            'daily_limit' => (int) env('LINKEDIN_DAILY_POSTS', 2),
            // strongest: simply the strongest job of the day (plus the remote one).
            'pick' => 'strongest',
        ],
    ],
];
