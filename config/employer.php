<?php

/*
| Allowed values for the employer forms. The frontend ships the same lists as
| dropdown options (src/lib/employer-options.ts); keep them in step.
*/
return [
    'industries' => [
        'Agriculture & Farming', 'Banking & Finance', 'Construction & Engineering',
        'Education & Training', 'Energy & Utilities', 'Government & Public Sector',
        'Healthcare & Pharmaceuticals', 'Hospitality & Tourism', 'Cruise & Maritime',
        'Information Technology', 'Insurance', 'Legal & Compliance',
        'Manufacturing', 'Marketing, Media & Advertising', 'Mining & Minerals',
        'NGO & Non-profit', 'Real Estate', 'Retail & Wholesale',
        'Telecommunications', 'Transport & Logistics', 'Recruitment & HR Services',
        'Other',
    ],

    'sizes' => ['1-10', '11-50', '51-200', '201-500', '501-1000', '1001-5000', '5000+'],

    // Upload limits, in kilobytes.
    'max_logo_kb' => 2048,
    'max_flyer_kb' => 5120,

    /*
    | Claiming a company that is already listed (CompanyClaims). An employer
    | proves it is theirs with a work email at the company's own domain.
    */
    'claims' => [
        // Days the confirmation link in the email stays valid.
        'link_days' => 3,

        // We hold no website for most listed companies. When this is on, a
        // confirmed work email whose domain spells the company's full name
        // (karibafoods.co.zw for "Kariba Foods") links it straight away. Off:
        // every claim on a company without a website on file waits for an admin.
        'match_domain_to_name' => env('EMPLOYER_CLAIM_MATCH_NAME', true),

        // Mailbox providers anyone can sign up with. An address here says
        // nothing about where a person works, so the claim goes to an admin.
        'personal_email_domains' => [
            'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'ymail.com', 'rocketmail.com',
            'outlook.com', 'hotmail.com', 'hotmail.co.uk', 'live.com', 'msn.com',
            'icloud.com', 'me.com', 'mac.com', 'aol.com',
            'proton.me', 'protonmail.com', 'pm.me', 'tutanota.com', 'tuta.io',
            'zoho.com', 'zohomail.com', 'yandex.com', 'yandex.ru', 'mail.com', 'mail.ru',
            'gmx.com', 'gmx.net', 'fastmail.com', 'hey.com', 'duck.com',
            // Zimbabwean internet providers that hand out customer mailboxes.
            'zol.co.zw', 'africaonline.co.zw', 'iwayafrica.co.zw', 'yoafrica.com', 'mweb.co.zw',
        ],

        // A "website" on one of these is a page on somebody else's site, so
        // its domain is not the company's.
        'shared_website_hosts' => [
            'facebook.com', 'fb.com', 'm.facebook.com', 'linkedin.com', 'instagram.com',
            'twitter.com', 'x.com', 'tiktok.com', 'youtube.com', 'wa.me', 'whatsapp.com',
            'google.com', 'sites.google.com', 'wordpress.com', 'wixsite.com', 'wix.com',
            'blogspot.com', 'weebly.com', 'linktr.ee', 'bit.ly',
        ],
    ],
];
