# Public website (Blade)

The public pages are rendered by this Laravel app directly, from the same models
the API uses. There is no separate frontend server for them: one codebase, one
deploy, PHP-only hosting.

## What is served

| Path | Page |
| --- | --- |
| `/` | Home: search, latest jobs (newest first), browse tabs |
| `/{hub}`, `/{hub}/category/{slug}`, `/{hub}/location/{slug}` | The job listing for a hub (`zimbabwe`, `remote`, `cruise-ship`), one of its categories or one of its towns |
| `/jobs` | The same listing, opening on local (Zimbabwe) jobs; `/jobs?hub=all` shows every hub |
| `/jobs/{slug}` | Job detail, with the apply route on the page |
| `/categories` | Category directory |
| `/companies`, `/companies/{slug}` | Employer directory (filters: name, hub, field, town, open roles, sort) and one employer's jobs (search and only the filters that apply to it) |
| `/cv*`, `/talent*`, `/employer*`, `/alerts/{token}`, `/embed*` | Application pages: static shells whose data comes from `/api/*` in the browser (`AppPages`) |
| `/admin` | Filament admin (session login, admins only) |
| `/blog`, `/blog/{slug}` | Articles |
| `/faq` | Questions and answers (`Faqs`), each answer linking to the page that serves it; carries the FAQPage markup. Edited in the admin under Content > FAQs (see SEO.md). `/faqs` redirects here |
| `/about`, `/contact` | What the site is and where its vacancies come from; how to reach the team, by topic (`PageController`). The email, phone and town shown come from Site settings. No ad positions on either page. `/about-us` and `/contact-us` redirect here |
| `/privacy`, `/terms`, `/cookies` | Policies |
| `/sitemap.xml`, `/sitemap-pages.xml`, `/sitemap-{hub}.xml`, `/sitemap-articles.xml`, `/robots.txt`, `/llms.txt`, `/ads.txt`, `/feed.rss`, `/indexnow-key.txt` | Crawler files |

Category URLs from before the fixed category list (for example
`/zimbabwe/category/ict-technology`) answer with a 301 to the category that
replaced them (`LegacyCategory`), so old search results keep working.

The JSON API is unchanged under `/api/*`.

## The job listing: one page, one address per state

Every listing URL renders the same page (`pages/jobs/index`, built by
`JobsController::listing`) with a filter already applied. `ListingUrl` decides
the single address of each state, and anything that arrives in another shape is
sent there with a 301:

| State | Address | Indexed |
| --- | --- | --- |
| A hub | `/zimbabwe`, `/remote`, `/cruise-ship` | yes |
| A hub and one category | `/{hub}/category/{slug}` | yes |
| A hub and one town | `/{hub}/location/{slug}` | yes |
| Later pages of the above | `...?page=2` (own canonical, "Page 2" in the title) | yes |
| Any search or further filter | the address above plus a query string | no (`noindex, follow`, no canonical) |
| Every hub together | `/jobs?hub=all` | no |

- `/jobs` opens on local jobs and is the same page as `/zimbabwe`; its
  canonical points there, so only `/zimbabwe` is indexed.
- `/jobs?hub=remote`, `/jobs?category=technology`, `/zimbabwe?location=harare`
  and the old site-wide `/jobs/category/{slug}` and `/jobs/location/{slug}`
  all redirect to the path form. A category wins the path over a town.
- A page with no jobs is `noindex` until it has listings again.
- Breadcrumbs are shown in the hero and repeated as BreadcrumbList JSON-LD:
  Home > Remote jobs > Technology. A job page continues the same trail:
  Home > hub > category > job.
- The filters offered (categories, towns, companies) are the ones that have
  live jobs in the hub being viewed. Hub tabs keep the search and filters, and
  on a search with no local matches the page points at the hubs that have some.
- Sitemaps: hub, category and town pages are in `sitemap-{hub}.xml`.
  `sitemap-pages.xml` deliberately leaves the listing out.
- Link to a category or town with `SiteData::categoryUrl()` /
  `locationUrl()` (the local page, or the busiest hub when there are no local
  jobs), or `route('hub.category', [$hub, $slug])`.

## Ads

`<x-ad-slot variant="leaderboard|sidebar|native" position="home_top">` reserves
the space; the unit is filled in the browser when it is visible and close to the viewport
(`resources/js/app.js`), so a unit in a collapsed panel never errors and the
first paint stays light. Placements:

- Home: top, after the first two rows of jobs, under the latest jobs, above the footer.
- FAQs: between the groups of questions, and above the footer.
- Job listing: under the hero, after every two rows of cards, in the filter
  sidebar, above the footer.
- Job page: under the header, in the sidebar, above "How to apply", above the
  footer, and inside a long description: one in the middle from 1,800
  characters of text, two near the thirds from 5,000 (`JobBody::parts`). It
  breaks, in order of preference, just above a heading near that place,
  between two paragraphs, above a heading a little further off (20% to 80%),
  and only then between two points of a long list (a numbered list carries
  on from its number after the advert) or at a line break after a full
  sentence. A sentence is never interrupted: solid text with no break in it
  is left whole.
- Companies: after every three rows, and at the bottom. A company page: after
  every two rows, and at the bottom.
- Categories: under the hero, after every two rows of cards, above the footer.
- Blog article: under the title, in the sidebar, under the article, and one
  inside a long text (1,500 characters or more; two from 5,000), above a
  heading where there is one (`ArticleBody::read`, which also gives the
  sidebar its "In this article" list and the reading time).
- CV builder: under the hero, under the builder, between the benefits and the
  steps, above the footer. Register my CV (`/talent/register`): under the
  hero, beside the form, above the footer.

Every position has a name, listed in `App\Domains\Admin\Services\AdPositions`
(a test fails if a page uses one that is not listed). They are run from the
admin, Settings, Advertising (`/admin/advertising`):

- one switch for all ads (off also drops Google's ad script);
- the AdSense publisher id and the default unit for each shape;
- each position on or off, and optionally its own ad unit: paste the unit's
  code from AdSense (or just its number). Only the unit's values are kept
  (slot, format, layout, size); the page writes its own tag, so the ad still
  loads lazily;
- two free-form boxes, printed as they are at the end of `<head>` and before
  `</body>`, for other code Google asks for (site verification, Auto ads,
  consent messages).

The publisher id also adds `<meta name="google-adsense-account">` and answers
`/ads.txt`. Saving clears the page cache.

### Partner promotions

The same positions also show our own, affiliate and client adverts, run from
the admin, Settings, Partner promotions (`/admin/promotions`, table
`promotions`, model `App\Domains\Admin\Models\Promotion`). A promotion is a
banner or poster image (the artwork is the advert), a card (headline, text,
button, optional picture or logo) or a widget (a partner's page in a frame,
such as a flight search). Where a partner or client supplied posters or
banners, use them, matched to the page's audience: a card is only for when
there is a logo or text and nothing else. A card with no picture is drawn as
a poster all the same: a coloured background ("Poster background" on the
promotion: `Promotion::THEMES`), the logo on a white plate, the headline
and a button. A long thin logo (a wordmark) stands for the partner's name; a
square one is a mark with no name in it, so the name is printed with the
headline. Every promotion, ours included, carries the one label "Sponsored".
A widget has a one-line caption above it saying what it is ("Book your next
flight": "Words with the widget" on the promotion).

Our own adverts are kept short and to the point: a card is one line in a wide
position (logo, headline, button, about as tall as a banner) and a short
stack in a narrow one. The headline is the advert. The line of text under it
is optional, the starter set has none, and when there is one it is held to
one line (two in a narrow position). Such a card has three looks
(`Promotion::LOOKS`: the theme's colours across the strip, a light card with
the colours behind the logo, a dark strip with a slanted block of colour),
and they take turns in the position like a partner's posters do: one card is
there three times, once in each look. The words change with the look: a card
can have two more headlines ("More headlines", `more_headlines`) and says the
next one each time it comes round (`Promotion::headlineFor`).

`App\Domains\Admin\Services\Promotions::fill()` decides, per position and
per page render, what a position shows:

- **Size decides the place.** A banner or widget goes where its size fits:
  wide (ratio 2.5 or more, such as 728 x 90) in the leaderboard and in-feed
  positions, boxes (300 x 250, 250 x 250) in the sidebar and in-feed
  positions, tall ones in the sidebar only. A landscape poster (1200 x 628,
  16:9) fits all three and is shown at an advert's size (520 wide at most;
  336 for a square), not the file's. With a "second size" it fits
  both, and the page shows the wide one where the position is wide and the
  box where it is narrow (container queries, so it follows the position, not
  the screen). A card fits everywhere. The admin can override the shapes or
  name exact positions.
- **AdSense keeps its share.** A position shared with AdSense goes to a
  partner for "Partner share" percent of page views (`ADS_PARTNER_SHARE`,
  default 50, set on the Advertising page) and to AdSense for the rest. Each
  position can also be set to AdSense only or partners only.
- **No position is left empty.** Where AdSense has a shared position, a
  promotion stands in for it: `<x-ad-slot>` prints both, the promotion
  showing and the unit waiting underneath with no height. When Google marks
  the unit `data-ad-status="filled"` and the unit and its frame have a real
  size, `resources/js/app.js` hides the promotion and shows the unit. The
  status alone is not trusted: ad blockers set "filled" on a unit they have
  emptied. Unfilled, blocked, or before the site is approved, the promotion
  stays as the advert. Only a position set to "AdSense only" has no
  stand-in.
- **A widget is never squeezed or blank.** A partner's widget (Trip.com's
  search boxes) is made at one size and is cut off when narrowed, so the
  browser fits it to its position: the wide version where there is room for
  it (at 85% or more), else the narrow one, else the nearest one scaled down
  whole. A widget position has no side padding, so a narrow sidebar still
  has room. The frame stays unseen until the widget has drawn. The page
  cannot look inside a partner's frame, so it goes by three things it can
  see (`fillFrame` in `resources/js/app.js`): the widget's page has arrived
  ("load"), the browser lets its address through (asked once, headers only:
  a blocker that stops the frame refuses this too, and Brave has been seen
  to block `/partners/ad/`), and two seconds have passed for the widget to
  build its search box. A frame the widget makes inside itself shows it
  sooner, but is not the test: it was, and a widget often makes none on a
  later visit, so widgets that had drawn stayed hidden. Until then, and
  for good if a blocker refuses it or it has not arrived within half a minute, the position shows
  the partner's own poster at the widget's size (Trip.com's photo and logo
  for that search box, `public/images/partners/trip/`, the "Picture" and
  "Second size" of the promotion) with the button over it, a normal
  affiliate link. So a Trip.com position shows Trip.com's artwork whether or
  not the search box loads, and nothing moves when it does. A Trip.com
  search box with no picture on file still gets its poster
  (`StarterPromotions::posters`, by its code or the widget number in its
  address), never a plain background. A widget with no
  poster on file gets the partner's name on a background of ours. A partner
  whose widget gives no such sign would simply never replace the poster.
- **No advert size in a picture's attributes.** Ad blockers hide pictures by
  their attributes: Brave's Shields hide any `<img width="728" height="90">`,
  whatever it shows and wherever it is served from, which left the position
  an empty box with only its "Sponsored" label. So `partials/promotion` never
  prints `width` and `height` on a promotion's picture: the shape goes in as
  a style, a ratio in lowest terms and the width in rem
  (`aspect-ratio: 364 / 45; width: 45.5rem`), which keeps the page from
  moving and matches no such rule. File names, links and the other sizes
  were tested in Brave and are not touched by it. To check a change here,
  open the page in Brave with Shields up.
- **A client's booked placement** ("Booked placement" on the promotion) has
  the positions it fits outright, ahead of the share and of everything else,
  between its start and end dates. Booked into named positions it fills
  every one of them; otherwise it shows once on a page.
- **A page mixes topics.** Each promotion has a topic (Scholarships, Printing,
  Hosting, Travel, or the client's name). Topics take turns down the page, the same
  topic never fills two positions in a row while another can go there, and
  no promotion repeats while others are left. When only a repeat or the
  topic just shown is left, AdSense has the position and that promotion only
  stands in. Which topic and which promotion is random by weight; a topic
  weighs as much as its heaviest promotion.
- **A partner's posters take turns.** When the promotion chosen for a
  position has others from the same partner and topic that fit it, up to
  three (`ADS_ROTATION`) share the position, fading from one to the next
  every six seconds (paused off screen and under the pointer). They change
  by themselves: there are no dots or arrows. Only adverts of one outline share a position (`Promotion::form()`:
  strips with strips, squares with squares, a strip with a square second size
  with its like), because the box is as tall as its tallest advert and a
  strip after a square would stand in a half empty box. Those sharing count
  as shown, so they do not come up again lower on the page. A widget never
  shares; a client's booked posters share only with that client's other
  booked ones.
- A promotion can be kept out of named positions ("Never in these
  positions", `not_positions`), for an advert whose shape sits badly in one
  place: Unicaf's landscape posters are kept out of `home_top`, the position
  under the home page's hero.
- Promotions can be limited to hubs or categories; pages say what they are
  about with `Promotions::context($hub, $category)`.

Links: an affiliate or paid link goes through `/go/{id}` (counts the click,
`rel="sponsored nofollow"`, disallowed in robots.txt); our own sites are
linked directly as normal links. Views are counted by a beacon to
`/go/{id}/seen` once a promotion has been on screen for a second. The list
shows views, clicks and click rate.

The banner library is `public/images/partners/` (`library.json` lists each
file with its size); uploads go to the public disk. File and folder names
avoid "ad" and "banner", which ad blockers hide. The starter set (our own two sites,
Unistudy China and Semita Print, then Unicaf, InterServer, Trip.com) is in
`App\Domains\Admin\Support\StarterPromotions`; the migration installs it, and
"Restore starter set" or `php artisan promotions:install` adds back any that
were deleted without touching edited ones.

The scholarship site link in the menu and footer is `SITE_SCHOLARSHIPS_URL`
(Settings, Site settings).

## Where the code lives

- `routes/web.php`: routes. The group drops session, cookie and CSRF middleware
  (every page is identical for every visitor) and adds the page cache.
- `app/Domains/Web`: controllers, the page cache middleware and view helpers
  (`JobBody` renders descriptions, `ApplyRoute` decides what Apply does,
  `ApplySection` moves a description's own "How to apply" section into the
  apply box so a job page says it once,
  `Seo` builds head bundles, `SiteData` holds shared facets).
- `resources/views`: `layouts/app.blade.php`, `components/*`, `pages/*`.
- `resources/css/app.css`, `resources/js/app.js`: Tailwind 4 and Alpine.js,
  built by Vite into `public/build`.
- `resources/icons.php`: inline SVG icons (lucide set).

## Speed

- **Page cache.** `CachePublicPage` stores each rendered page on disk for
  `SITE_PAGE_CACHE_TTL` seconds (default 300) and replays it without touching
  the database. Responses carry `Cache-Control: public, s-maxage=...` and no
  cookies, so Cloudflare can cache them too. `X-Page-Cache: HIT|MISS` shows
  which path served a response. `php artisan cache:clear file` empties it.
- In production also run `php artisan config:cache route:cache view:cache` and
  make sure OPcache is enabled.

## Settings (`config/site.php`)

| Env | Purpose |
| --- | --- |
| `SITE_GTM_ID` | Google Tag Manager container id |
| `GA_MEASUREMENT_ID` | Google Analytics 4 measurement id (`G-...`). Adds the Analytics tag to public pages. Leave empty when Analytics is set up inside Tag Manager, or visits are counted twice |
| `GA_PROPERTY_ID` | Numeric GA4 property id the admin Insights page reads |
| `ADS_ENABLED` | Site-wide ad switch (default on); also a switch in the admin |
| `ADSENSE_PUBLISHER_ID` | AdSense publisher (`pub-...`); also drives `/ads.txt` |
| `ADSENSE_SLOT_LEADERBOARD`, `ADSENSE_SLOT_SIDEBAR`, `ADSENSE_SLOT_NATIVE` | Ad unit ids. A placement with no id renders nothing in production |
| `SITE_CONTACT_EMAIL`, `SITE_CONTACT_LOCATION` | Footer contact details |
| `SITE_PAGE_CACHE_TTL` | Page cache lifetime in seconds; `0` disables |
| `SEO_FRONTEND_URL` | Public origin used in canonicals and sitemaps. Must be the same host as `APP_URL` once this app is the public site: that is also what switches `sitemap-pages.xml` (home, directories, the tools) into the sitemap index |

## Build and deploy

One command builds the assets and writes `career-canvas-deploy.zip` (app, vendor
and built assets; no `.env`, logs, caches, uploads or tests):

```bash
npm install            # first time only
npm run package
```

On the server: upload and extract the zip over the app folder (the server keeps
its own `.env` and `storage/app`), then run

```bash
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan cache:clear file   # drops the old rendered pages
```

The zip carries the local `vendor` folder as it is, dev packages included. On a
host with Composer, `composer install --no-dev --optimize-autoloader` after
extracting trims it.

The web root is `public/`. The only scheduler requirement is still the
one-minute `php artisan schedule:run` cron. It is part of every deploy: in
cPanel > Cron Jobs, every minute,

```cron
* * * * * cd /home/USER/path-to-app && php artisan schedule:run >> /dev/null 2>&1
```

Without it no jobs are collected, alerts are not sent and expired jobs stay
up. To confirm it works, open `/admin/sources` about 15 minutes after the
deploy: the first card must read "Sources being collected". "Collector: Not
running" means the cron job is missing or has stopped.

## Also in this app

The pages that used to exist only in the React app are here now: the CV builder
and CV orders, the CV database and registration, the employer portal, the embed
widget, sign-in, and the admin (Filament, `/admin`). Before production:

- the PHP `intl` extension (and `zip` for Excel files, `openssl` for the
  Analytics sign-in), `php artisan filament:assets`, and an admin made with
  `php artisan admin:create`;
- real `MAIL_*` settings (job alerts, notifications);
- `SEO_FRONTEND_URL` equal to `APP_URL`;
- `php artisan storage:link` (uploads and social flyers need public URLs).

## The three panels

Three Filament panels share one look and one sign-in
(`app/Providers/Filament`, shared setup in `Concerns/ConfiguresPanel`):

| Panel | Path | For | Code |
| --- | --- | --- | --- |
| Admin | `/admin` | site staff | `app/Filament/{Resources,Pages,Widgets}` |
| Recruitment workspace | `/recruit` | employers | `app/Filament/Employer` |
| My account | `/account` | job seekers | `app/Filament/Candidate` |
| Advertising | `/advertiser` | businesses that booked an advert | `app/Filament/Advertiser` |

`User::canAccessPanel` lets each role into its own panel only
(`App\Filament\Support\Panels`). The advertising panel is the exception: any
account may open it, because an employer can book adverts too, and it shows a
person only their own bookings. Client advertising (the `/advertise` page,
booking, payment, review and reports) is described in `ADVERTISING.md`. Every employer screen is limited to the
signed-in company's rows and every candidate screen to the signed-in person's.

- **Recruitment workspace**: jobs (draft, submit for review, renew, close), the
  applicant pipeline (new, reviewed, shortlisted, interview, offer, hired,
  rejected, withdrawn) with notes, a 1 to 5 score, tags, interviews and emails
  to the applicant, the company profile and the jobs widget. Applicants can
  also be added by hand or imported. An employer sees the name, email, phone,
  profile and main CV of people who applied to their own jobs.
- **Company ownership** (`App\Domains\Employer\Services\CompanyClaims`): most
  companies were listed by us from their adverts before anyone from the
  company signed up. An employer's jobs go to the company their profile is
  linked to (`employer_profiles.company_id`); a matching name alone never puts
  them on a listed company's page. On the company profile form a new employer
  can pick their company from the ones already listed (typing its exact name
  picks it for them); an existing one uses "Link a listed company". Both
  employer screens have it: `/recruit` (Company profile) and the profile tab of
  `/employer/dashboard` (endpoints in `EMPLOYER_API.md`, section 1). The link
  takes proof:
  - a work email at the company's own domain. We email a signed link
    (`/employer/company-claim/...`, valid `employer.claims.link_days`); opening
    it links the company at once when the address is at the domain of the
    company's website on file, or, for a company with no website on file, at a
    domain that spells the company's full name (`EmailDomains::namesCompany`,
    switch: `EMPLOYER_CLAIM_MATCH_NAME`);
  - otherwise an admin: a personal mailbox (the list in `config/employer.php`)
    gets no link, and a company address at another domain is confirmed and
    then waits. Admin, Employers: the "Company link" column and filter,
    "Approve link" and "Reject link" (both logged, the employer is emailed).

  Until a link is approved the employer's jobs go under a company page of their
  own; approval moves them across and folds that page in.
- **Merging companies** (Admin, Companies, "Merge";
  `App\Domains\Jobs\Services\CompanyMerger`): the duplicate's jobs and employer
  accounts move to the company that is kept, which also takes any detail it
  was missing. The duplicate's address stays in `company_aliases`, so its old
  page answers with a 301 and a later advert under the old name is filed with
  the company that was kept instead of bringing the duplicate back. A company
  an employer manages keeps its own logo when a scraped advert shows another.
  Companies listed from adverts under two spellings of one name are merged
  without anyone asking, every hour (`companies:merge-duplicates`, see
  docs/AGGREGATION.md); the button is for names that are only alike.
- **Excel**: jobs and applicants import from and export to `.xlsx` or CSV
  (`App\Support\Spreadsheet`, `ApplicantSheet`, `JobPostSheet`). `.xlsx` needs
  PHP's `zip` extension; without it exports are CSV and an `.xlsx` upload is
  refused with a message. Imported jobs are always drafts; importing the same
  applicants sheet twice updates rows instead of doubling them.
- **My account**: applications and their stage (with withdraw), a tracker for
  jobs applied to elsewhere, saved jobs, job alerts, documents, CVs and the
  profile employers see.
- **One sign-in**: the public pages keep an API token in the browser, the
  panels a session. `PanelSessionController` carries a sign-in both ways
  (`/panel/enter`, `/panel/site-session`, `/panel/leave`, `/signed-out`), so
  nobody types a password twice and signing out of one signs out of the other.
- **Insights** (`/admin/insights`): visitors, page views, top pages, channels
  and countries from the GA4 Data API (`App\Domains\Admin\Services\GoogleAnalytics`),
  cached for 15 minutes. Connected in Site settings with the property id and a
  Google service-account key file (stored encrypted); the Insights page lists
  the steps until it is connected.
- **Sources** (`/admin/sources`): every site jobs are collected from, with the
  link it is read from, a status (working, failing, no live jobs, not run yet,
  off), the reason in plain words, live jobs and jobs added in 7 days
  (`App\Domains\Aggregation\Support\SourceReport`). The raw errors stay under
  Collection runs. "Check now" clears a source's last-run time so the next
  15-minute collector run takes it (there is no queue worker to hand it to).
  A collector that has stopped altogether (cron not running) is reported once,
  on the Sources screen, the dashboard and the menu, instead of turning every
  source "failing". Jobs are tied to a source by its name, so renaming a
  source in the admin renames it on its jobs too.

The older `/employer/dashboard` page stays for paid boosts (Paynow) and is
linked from the workspace.

Related notes: job alerts, the newsletter and the subscriber lists (see
[NEWSLETTER.md](NEWSLETTER.md); WhatsApp numbers are stored, sending waits
for the `WHATSAPP_*` keys), the free CV watermark (`CvWatermark`, `CV_WATERMARK`),
and the social flyer and posting module (`app/Domains/Social`,
`config/social.php`; off until the Facebook and LinkedIn keys are set).
