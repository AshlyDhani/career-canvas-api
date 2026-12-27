<?php

/*
| Public website (Blade pages) settings: analytics, ads and contact details.
| Everything is env-overridable; nothing secret lives here.
*/

return [
    // Google Tag Manager container. Empty disables the snippet.
    'gtm_id' => env('SITE_GTM_ID', 'GTM-KS2P6HDK'),

    // Google Analytics 4. The measurement id (G-XXXXXXX) adds the tracking tag
    // to every public page: leave it empty when Analytics is already set up
    // inside Tag Manager, or visits are counted twice. The property id (a
    // number) is what the admin Insights page reads its reports from; the key
    // it signs in with is uploaded in the admin panel, never kept here.
    'ga' => [
        'measurement_id' => env('GA_MEASUREMENT_ID'),
        'property_id' => env('GA_PROPERTY_ID'),
    ],

    // The site-wide ad switch. Off removes every ad position and the AdSense
    // loader from the public pages. Also a switch in the admin (Advertising).
    'ads' => [
        'enabled' => (bool) env('ADS_ENABLED', true),
        // Partner promotions (our own and affiliate banners, set in the admin)
        // share the ad positions with AdSense. This is the percent of page
        // views a shared position gives to a partner; AdSense gets the rest.
        'partner_share' => (int) env('ADS_PARTNER_SHARE', 50),
        // A partner with several posters shows up to this many in one
        // position, taking turns. 1 turns the rotation off.
        'rotation' => (int) env('ADS_ROTATION', 3),
    ],

    // Our scholarship site, linked from the menu and the footer. Empty removes the links.
    'scholarships_url' => env('SITE_SCHOLARSHIPS_URL', 'https://unistudyinchina.com/'),

    // Extra code printed as it is on every public page: at the end of <head>
    // and just before </body>. For the snippets Google hands out (site
    // verification, Auto ads, consent messages). Set in the admin (Advertising).
    'head_code' => env('SITE_HEAD_CODE'),
    'body_code' => env('SITE_BODY_CODE'),

    'adsense' => [
        // AdSense publisher id, without the "ca-" prefix. Also drives /ads.txt.
        'publisher_id' => env('ADSENSE_PUBLISHER_ID', 'pub-9895651071480322'),
        // Ad unit ids from the AdSense dashboard. A placement with no unit id
        // renders nothing (Auto ads, if enabled in AdSense, still work).
        'slots' => [
            'leaderboard' => env('ADSENSE_SLOT_LEADERBOARD'),
            'sidebar' => env('ADSENSE_SLOT_SIDEBAR', '8381498299'),
            'native' => env('ADSENSE_SLOT_NATIVE'),
        ],
    ],

    'contact_email' => env('SITE_CONTACT_EMAIL', 'hello@zimbabwejobs.co.zw'),
    'contact_phone' => env('SITE_CONTACT_PHONE', '+263 78 744 3918'),
    'contact_location' => env('SITE_CONTACT_LOCATION', 'Harare, Zimbabwe'),

    // Social profile URLs; empty ones are not rendered.
    'socials' => array_filter([
        'facebook' => env('SEO_SOCIAL_FACEBOOK'),
        'twitter' => env('SEO_SOCIAL_X'),
        'linkedin' => env('SEO_SOCIAL_LINKEDIN'),
        'instagram' => env('SEO_SOCIAL_INSTAGRAM'),
    ]),

    // CV builder. Free PDFs carry a small line at the foot of each page; people
    // who have paid for a CV writing package get clean ones.
    'cv' => [
        'watermark' => (bool) env('CV_WATERMARK', true),
        // Leave empty for the default: "Created with the free {site} CV builder · {domain}".
        'watermark_text' => env('CV_WATERMARK_TEXT'),
    ],

    // Seconds a rendered public page is reused before it is rebuilt. 0 disables.
    'page_cache_ttl' => (int) env('SITE_PAGE_CACHE_TTL', 300),
];
