# Job alerts: the newsletter and the subscriber lists

People leave an email address or a WhatsApp number in the alert box on the
site, with what they want to hear about: job types (Zimbabwe, Remote, Cruise
Ship), categories, cities, and daily or weekly. Each subscriber is then sent
only the new jobs that match their own choices.

Code: `app/Domains/Shared` (subscribers, matching, sending) and
`app/Filament` (the admin screens). Defaults: `config/newsletter.php`.

## In the admin panel (`/admin`, People)

| Screen | What it is for |
| --- | --- |
| **Subscribers** | The email and WhatsApp lists. Tabs split them (All, Email, WhatsApp, Unsubscribed). Add one by hand, import a pasted list, edit someone's choices, stop or restart sending, delete, and download the list (the CSV follows the tab and filters). Per row: preview the newsletter that subscriber would get, or send their alert now. A subscriber's form lists everything they were sent. |
| **Newsletter** | The switch for automatic sending, the hour it starts, the hourly cap, how many jobs an email lists, an optional note printed at the top of every newsletter, the CV boxes switch and the WhatsApp Channel link. Buttons: Preview (newsletter and welcome email), Send me a test, Send due alerts now. The cards at the top show whether email delivery is connected, who is due and what went out in the last day. |
| **Send log** | Every newsletter and confirmation that went out or failed, with the reason for a failure. Lines older than 180 days are dropped. |

Rules the screens keep to:

- The manage/unsubscribe token is a credential. It is never shown, and
  previews and test copies use a stand-in subscriber, so their links cannot
  change or stop a real alert.
- An import never switches back on someone who unsubscribed, and leaves
  anyone already on the list exactly as they are.
- Stopping a subscriber keeps the row (marked unsubscribed), so a later import
  cannot re-add them by accident. Delete removes the row and its history.

## The popup on the site

Besides the box in the footer, the pages people read (home, job listings, job
pages, companies, categories, articles, FAQs) invite visitors to job alerts in
a popup (`resources/views/partials/alert-prompt.blade.php`, `alertPrompt` in
`resources/js/app.js`).

- It opens after 15 seconds on a page, or once the visitor has scrolled 40% of
  the way down it (never in the first 4 seconds), and never over another dialog
  or while they are typing. Signed-in employers and admins do not get it.
- It takes the email address or WhatsApp number, then hands over to the same
  preferences dialog as the footer box. On a job, category or hub page that
  hub and category are already ticked.
- Showing it sets the cookie `jz_alert_prompt` in the visitor's browser, so it
  is not shown again on every page: for 30 days by default, and for a year once
  they subscribe (from the popup or the footer). The Cookie Policy page names
  this cookie; keep the two in step.
- Admin, People, Newsletter, "Popup on the site": the on/off switch and the
  number of days. Server defaults: `JOB_ALERTS_POPUP`, `JOB_ALERTS_POPUP_DAYS`.

## How the sending works

`subscribers:send-digest` (the schedule runs it **every hour** with
`--scheduled`; it needs only the `schedule:run` cron):

1. With `--scheduled` it stops straight away while the newsletter is paused,
   or outside the sending hours (07:00 to 20:59 Harare time by default; the
   start hour is set on the Newsletter screen).
2. It takes the subscribers who are due: never messaged, or daily and last
   sent 20+ hours ago, or weekly and last sent about 7 days ago.
3. For each, `JobAlertMatcher` finds the open jobs published since their last
   message (never further back than 7 days) that match their choices. Nothing
   new: skipped, and they stay due for the next hour.
4. `JobAlertSender` sends it (email, or WhatsApp once connected), stamps
   `last_sent_at`, and writes a line to `subscriber_deliveries`.
5. It stops at the hourly cap (200 by default). The rest are still due, so the
   next hourly run carries on from there. That is how a long list stays under
   the host's emails-per-hour limit.
6. A send that failed is tried again after six hours, not every hour. An
   address that keeps failing shows under Send log, Failed: stop that
   subscriber there, since repeated bounces hurt the sending reputation.

Run by hand without `--scheduled` it ignores the pause, the hours and the
cap. `--dry-run` lists who would get what and sends nothing.

Someone who subscribes mid-morning gets their first newsletter with the next
hourly run, then every day or week at the start hour.

### Production checklist

- Real `MAIL_*` settings in `.env`. With `MAIL_MAILER=log` nothing reaches an
  inbox; the Newsletter screen shows "Email delivery: Not set up".
- `APP_URL` is the public address: the logo in the emails and the one-click
  unsubscribe link are built from it.
- The `schedule:run` cron (see WEBSITE.md).
- Set "Most emails per hour" below the hosting account's hourly limit.
- SPF and DKIM records for the sending domain, or the big mailbox providers
  put the newsletter in spam. Every newsletter already carries the
  `List-Unsubscribe` one-click headers they ask bulk senders for.

## The email templates

`resources/views/emails`. Every mail extends `layout.blade.php`: the logo, a
navy headline card, then a stack of rounded cards (`<x-email.card>`), then
the small print.

| File | Mail |
| --- | --- |
| `job-digest.blade.php` | The newsletter: one card per job, "see all", the subscriber's alert, CV boxes, WhatsApp Channel box |
| `subscription-confirmed.blade.php` | Welcome mail, and the confirmation after changing preferences |
| `it-jobs.blade.php` | The Technology jobs forward |
| `partials/job.blade.php` | One job card |
| `partials/cv-services.blade.php`, `partials/whatsapp-channel.blade.php` | The boxes under the jobs |
| `text/*` | The plain-text part of each mail |

Account notifications (application updates and so on) use Laravel's own
layout with the same colours and logo: `resources/views/vendor/mail`.

Things to keep when editing them:

- Tables and inline styles only. Mail clients drop most modern CSS.
- The only image is our logo (`public/images/email/logo.png`), with alt text
  styled as the wordmark. Company logos are hotlinked from other sites and an
  email cannot replace an image that fails, so jobs show a coloured initials
  tile instead (`EmailStyle::tile`).
- Look at them without sending: locally at `/_preview/email`, or on any
  server from the Newsletter screen's Preview button.

## WhatsApp: what exists and what is still to do

Today WhatsApp numbers are collected with the same preferences as email, and
managed on the same Subscribers screen. Nothing is sent to them yet.

Ready in the code:

- `WhatsAppSender` sends an alert through the WhatsApp Business Cloud API as
  an approved template message. The same hourly run handles both channels, so
  the day `WHATSAPP_TOKEN`, `WHATSAPP_PHONE_NUMBER_ID` and `WHATSAPP_TEMPLATE`
  are set, the waiting numbers start receiving their matching jobs.
- The template to submit in WhatsApp Manager (four body variables; Meta
  decides whether it counts as Marketing or Utility):

  > *{{1}} new jobs match your alert on Zimbabwe Jobs:*
  > {{2}}
  > See them all: {{3}}
  > Change or stop these alerts: {{4}}

  `{{4}}` is the subscriber's own `/alerts/{token}` page, the same one the
  emails link to, so a WhatsApp subscriber can always leave by themselves.

- The WhatsApp Channel link (Newsletter screen). When set, a "Follow the
  channel" button shows after someone subscribes and in every email.

Limits that come from WhatsApp, not from this app (checked December 2026;
confirm against Meta's current documentation before building on them):

- A website cannot make someone follow a Channel. The person taps the link,
  then Follow.
- Meta's official Business API sends messages to people. We found no official
  API for publishing posts to a Channel; the tools that offer it are
  unofficial and risk the number being banned. Until Meta offers one, Channel
  posts are made by hand in the app (the daily flyers from the social module
  are ready-made content for it).
- Messages a business starts are charged per message by Meta, and each
  recipient must have opted in (the alert form is that opt-in).
- Stopping by replying STOP would need an inbound webhook that marks the
  subscriber as unsubscribed. That is not built; the link in every message is
  the way out for now.
