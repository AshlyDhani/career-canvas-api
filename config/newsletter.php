<?php

/*
| The job-alert newsletter: each subscriber is sent the new jobs matching
| their choices (app/Domains/Shared). These are the server defaults; an admin
| changes the everyday ones in the panel (People, Newsletter), and a value
| saved there wins over the one here. See AlertSettings.
*/

return [
    // The master switch for the automatic sends. Off pauses the schedule only:
    // people can still subscribe, and an admin can still send by hand.
    'enabled' => (bool) env('NEWSLETTER_ENABLED', true),

    // The clock the sending hours below are read on.
    'timezone' => env('NEWSLETTER_TIMEZONE', 'Africa/Harare'),

    // The schedule wakes every hour. It sends from this hour...
    'send_hour' => (int) env('NEWSLETTER_SEND_HOUR', 7),
    // ...until this one, so nobody is mailed in the middle of the night.
    'last_hour' => (int) env('NEWSLETTER_LAST_HOUR', 20),

    // Most jobs listed in one message. The rest are behind "see all".
    'max_jobs' => (int) env('NEWSLETTER_MAX_JOBS', 10),

    // Most messages sent in one hourly run. Shared hosting caps how many
    // emails an account may send in an hour; whoever is left over is picked
    // up by the next run, so a long list is spread through the day.
    'max_per_run' => (int) env('NEWSLETTER_MAX_PER_RUN', 200),

    // How far back the first message to a new subscriber reaches, and the
    // furthest any message looks after a quiet spell.
    'lookback_days' => (int) env('NEWSLETTER_LOOKBACK_DAYS', 7),

    // A short note printed at the top of every newsletter. Empty: none.
    'intro' => env('NEWSLETTER_INTRO'),

    // Show the CV builder and CV writing boxes under the jobs.
    'promote_cv' => (bool) env('NEWSLETTER_PROMOTE_CV', true),

    // The invite link of the WhatsApp Channel (https://whatsapp.com/channel/...).
    // Shown after someone subscribes and in every email. Empty: not shown.
    'whatsapp_channel_url' => env('WHATSAPP_CHANNEL_URL'),

    // The popup that invites visitors of the public pages to job alerts, and
    // the days it stays away from a browser it has been shown in (a cookie
    // remembers it; see the Cookie Policy page).
    'popup' => (bool) env('JOB_ALERTS_POPUP', true),
    'popup_days' => (int) env('JOB_ALERTS_POPUP_DAYS', 30),

    // Days a row of the send log is kept.
    'log_days' => (int) env('NEWSLETTER_LOG_DAYS', 180),
];
