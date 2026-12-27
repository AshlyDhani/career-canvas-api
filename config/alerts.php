<?php

/*
| Inboxes that receive every new job filed under the Technology category
| (`jobs:send-it-alerts`). They are listed in IT_ALERT_RECIPIENTS in .env
| (comma-separated), never here: this repository is public. With none set,
| nothing is forwarded.
*/

$recipients = array_filter(array_map(
    fn (string $address) => strtolower(trim($address)),
    explode(',', (string) env('IT_ALERT_RECIPIENTS', '')),
));

return [
    'it_recipients' => array_values(array_unique($recipients)),
];
