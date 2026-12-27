# Client advertising

A business books an advert on the site by itself: it reads `/advertise`, picks a
format and a length of run, uploads its artwork, pays, and gets a sign-in to a
dashboard with its figures and a PDF report. The office checks each advert
before it shows.

This sits on top of the partner promotions described in `WEBSITE.md` ("Partner
promotions"). A booking that is paid and approved becomes one booked
`Promotion` row, and from there the site shows and counts it like any other.
Nothing in the promotions code knows about bookings.

## What a client sees

| Address | What |
| --- | --- |
| `/advertise` | The audience, the formats and prices, artwork sizes and rules, how it works, the booking form, questions |
| `/advertise/booking/{token}` | One booking: pay or pay again, bank details, review and run status |
| `/advertiser` | The advertiser panel: dashboard, each advert's figures day by day, PDF report, replace artwork |

The booking form posts to the API:

| Call | What |
| --- | --- |
| `POST /api/partner-bookings` | Book, upload the artwork, make or find the account, start the payment |
| `GET /api/partner-bookings/{token}` | Where the booking stands (re-checks Paynow while unpaid) |
| `POST /api/partner-bookings/{token}/pay` | Pay again, or switch how to pay |
| `POST /api/partner-bookings/{token}/paynow-callback` | Paynow's own result, checked by its hash |

**Never put "ad", "advert", "banner" or "sponsor" in an address, a file name, an
upload folder, or an id or class on these pages.** Ad blockers hide and block by
those words, and a client must be able to book with one switched on. That is
why the API says `partner-bookings`, the script is `resources/js/pages/booking.js`,
uploads go to `storage/app/public/partners`, and the page sections are
`#packages`, `#requirements`, `#book`.

## The life of a booking

1. **Booked.** `BookingController::store` checks everything first (package on
   sale, a place free, artwork size, the mobile money number), then finds or
   makes the account, saves the booking and its artwork, and starts the
   payment. If the payment cannot be started the booking is kept and its page
   offers to pay again.
2. **Paid.** Paynow's callback or the status check settles it
   (`CampaignSettlement`). A bank transfer is settled by hand: Sales, Advert
   bookings, "Mark as paid".
3. **Approved.** Sales, Advert bookings, "Approve" (or "Send back" with a
   reason, after which the client uploads new artwork from their panel).
4. **Live.** Once it is both paid and approved, in either order,
   `CampaignPlacement::activate` makes the booked `Promotion` and sets the
   run: it starts now, or on the date the client asked for, and ends that many
   days later. The days are counted from going live, never from booking.
5. **Ended.** The promotion's own end date takes it off the site.
   `advertising:sync` emails the client once, with a link to the report.

An account is whoever is signed in on the site; otherwise the email decides. A
known email must come with its password, a new one becomes an account with the
`advertiser` role. The advertiser panel is open to every role, so an employer
can book adverts with the account they already have, and it only ever shows a
person their own bookings.

## Packages and prices

Sales, Advert packages (`ad_packages`). A package is a kind of advert (banner
image or a card made from words), the kind of position it fills (wide banner,
sidebar box, in the job feed), optionally a list of exact positions, a price
for each length of run, and how many clients may hold it at once. The page and
the checkout both read the price from the package, so the page cannot show a
figure the checkout does not charge.

Three packages are installed with the table (`StarterPackages`). **Their prices
are placeholders: set your own before sending clients to the page.**
`php artisan advertising:install` puts back any that were deleted and never
changes one that exists.

Artwork sizes come from `CreativeSpec` and are the same three everywhere: the
page prints them, the form checks them in the browser, the API checks them
again. A banner must be the stated size or a sharper copy of the same shape,
up to three times the pixels.

## The audience figures

Sales, Advertise page (`MediaKit`). Visitors and page views are what the office
typed in, or the last 28 days from Google Analytics when it is connected (Site
settings). Live jobs, new jobs, employers hiring and alert subscribers are
counted from the database. A figure that is missing or too small to be worth
showing is left off the page. Nothing is estimated. The same screen holds the
bank details shown to clients who pay by transfer.

## Figures and the report

The site already keeps a running total of views and clicks on each promotion
(a view counts when half of it has been on screen for a second; bots are left
out). `CampaignStats::sync` reads those totals and books what was gained since
the last count to today's row in `ad_campaign_days`. It runs every ten minutes
(`advertising:sync`) and whenever a dashboard or report is opened, so the
figures a client sees are current.

The report (`CampaignReport`, view `advertising/report.blade.php`) is made with
dompdf: totals, impressions and clicks as two separate charts, the advert
itself, and the day by day table. Clients download it from their panel, the
office from Advert bookings.

## Settings

| Setting | For |
| --- | --- |
| `ADVERTISING_NOTIFY_EMAIL` | Who in the office hears about a new booking, a payment and new artwork. Falls back to `CV_ORDER_NOTIFY_EMAIL`, then the site's contact email |
| `ADVERTISING_TIMEZONE` | The clock the days are counted on. Default `Africa/Harare` |
| `PAYNOW_USD_ID`, `PAYNOW_USD_KEY` | Online payment. Without them the page offers bank transfer only |

Upload limit, how far ahead a start date may be and the upload folder are in
`config/advertising.php`.

## Deploying it

- `php artisan migrate` (three new tables, and the starter packages).
- `php artisan storage:link` must be in place: the artwork is served from
  `public/storage`.
- The one-minute `schedule:run` cron already used by the collectors also runs
  `advertising:sync`.
- Rebuild the assets (`npm run build`): the page has its own script.
- Then, in the admin: set the prices (Advert packages), the audience figures
  and bank details (Advertise page), and read the questions and rules on the
  page. Those words are in `AdvertiseContent`.

## Where the code lives

| What | Where |
| --- | --- |
| Models, services, controllers, commands | `app/Domains/Advertising` |
| Routes | `routes/advertising.php` |
| Pages | `resources/views/pages/advertise`, `resources/js/pages/booking.js` |
| Report | `resources/views/advertising/report.blade.php` |
| Advertiser panel | `app/Filament/Advertiser`, `app/Providers/Filament/AdvertiserPanelProvider.php` |
| Admin screens | `app/Filament/Resources/AdCampaignResource`, `AdPackageResource`, `app/Filament/Pages/ManageMediaKit.php` |
| Tests | `tests/Feature/Advertising` |
