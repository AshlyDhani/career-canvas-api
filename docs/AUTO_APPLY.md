# Auto apply

A job seeker uploads their own CV and cover letter as the HTML files they
designed. When a job they could apply for is listed, the site rewords both for
that advert, prints them as PDFs and emails them to the address the advert
gives, with a copy to the job seeker.

Code: `app/Domains/AutoApply`. Screens: `/account/matching-jobs`,
`/account/auto-apply` and `/account/auto-applications` (job seeker),
`/admin/auto-apply` and `/admin/auto-apply-log` (admin).

## What happens to one advert

1. **Match** (`JobMatcher`). Only adverts that are open, were listed after the
   person's "jobs listed since" date, are in the fields they chose, pass their
   title words, take applications by email (`ApplyRoute` says `instructions`
   and finds an address), and have not been answered by this person before.
   This step costs nothing; it exists to keep the next one small.
2. **Write** (`ClaudeApplicationWriter`). One request to the Claude API with
   the person's cover letter and CV (the `<body>` of each) and the advert. The
   answer says whether the job is a fit, and if so gives the new cover letter
   body, a list of find-and-replace changes to the CV, the covering email and
   anything the person must do themselves ("the advert wants certified
   copies"). The prompt forbids adding any fact that is not in the person's
   documents.
3. **Print** (`PdfRenderer`). The letter is set into the person's template,
   the CV changes are applied, and both are printed by a real browser engine.
   Each result is held against how the person's own file prints: a letter that
   runs to more pages, or has text cut off by a fixed-size page, is written
   once more ("a fifth shorter") and held for the person if it still does not
   fit. A CV whose changes spoil the page goes out unchanged.
4. **Send or wait** (`AutoApply::deliver`). In "review" mode the person gets
   an email with both PDFs and a signed link to a page with a Send button. In
   "automatic" mode the application goes at once, unless it carries a warning.
   The email to the employer leaves from the site's mailbox under the person's
   name, with Reply-To and Cc set to the person. A sent application is added
   to the person's job tracker as Applied.

Every advert read leaves a row in `auto_applications` whatever became of it
(sent, waiting, skipped, not a fit, failed). That row is also what stops the
same advert being answered twice, so rows are never deleted. The one exception
is a "not interested" the person takes back before anything was written for it.

## Jobs for me: the person's own list

`/account/matching-jobs` (`MatchingJobResource`) lists every open advert in the
hubs, fields and title words the person chose, newest first, whether or not
auto apply can answer it. Adverts applied to on the employer's own site, and
ones older than the "jobs listed since" date, are on the list too: the person
deals with those by hand. Listing costs nothing (`JobMatcher::fitting`, no
reading by the writer).

Each row shows where the advert stands for that person. Nothing is stored for
the page alone; the standing is read from records that already exist:

| Shown as | Read from |
| --- | --- |
| Applied, with the day | an `auto_applications` row that was sent, their job tracker entry past "saved", or their application on the site |
| Waiting for you to send / Being written | the `auto_applications` row |
| Not interested | an `auto_applications` row with status `skipped` |
| Judged not a fit | the writer's verdict on the row |
| Not applied | none of the above |

What the person can do on a row:

- **Apply for me** (`AutoApply::request`): queues the advert to be written on
  the next run, whatever the run would have chosen. Only for adverts that take
  email, and only on an account that may run auto apply. It always waits for
  their Send.
- **I applied** (`AutoApply::appliedByHand`): they applied themselves; they
  give the day. It goes into their job tracker as Applied, and anything auto
  apply had waiting for that advert is not sent.
- **Not interested** (`AutoApply::decline`): the advert is set aside and auto
  apply never writes for it. Several can be ticked and set aside at once.
- **Interested again** (`AutoApply::reconsider`): takes back a "not
  interested", for an advert nothing was written for.

The tabs are To apply, Applied, Not interested and All. An advert the person
applied for stays under Applied after it closes, for as long as the listing
itself is kept; the job tracker holds the lasting record, with the stages
after applying (interview, offer).
## Who may use it

Each application written is paid for by the site, so a job seeker cannot switch
it on for themselves. An admin allows them at `/admin/auto-apply` (the toggle,
or "Allow a job seeker" by email). `AUTO_APPLY_OPEN=true` allows everybody who
opens the page from then on.

Limits: a person's own daily limit (at most `AUTO_APPLY_MAX_DAILY`, default
10), three adverts read per application allowed per day, and
`AUTO_APPLY_PER_RUN` adverts (default 3) per scheduler run over everybody,
starting with whoever has waited longest.

## Setting it up on a server

```
AUTO_APPLY_ENABLED=true
ANTHROPIC_API_KEY=sk-ant-...
# One of the two:
AUTO_APPLY_CHROME=/usr/bin/chromium
AUTO_APPLY_GOTENBERG_URL=https://gotenberg.example.com
# Optional
AUTO_APPLY_FROM=applications@zimbabwejobs.co.zw
AUTO_APPLY_MODEL=claude-opus-5-5
AUTO_APPLY_EFFORT=high
```

Then run the check, which changes nothing and sends nothing:

```
php artisan applications:auto-apply-check
```

It reports the switch, whether the API key and model are accepted, and whether
a test page really prints here. The printing is the part that differs between
hosts: it needs either a Chrome or Chromium program PHP is allowed to start
(`proc_open`), or a [Gotenberg](https://gotenberg.dev) service reachable over
HTTP. dompdf, which the site uses elsewhere, cannot print these templates
(they use CSS grid and flexbox).

While `AUTO_APPLY_ENABLED` is off the job seeker screens do not exist and the
scheduler entry is not registered.

## Running it

The scheduler runs `applications:auto-apply` every quarter of an hour in the
background. By hand:

```
php artisan applications:auto-apply --dry-run          # list what would be read
php artisan applications:auto-apply --user=a@b.co.zw   # one person
php artisan applications:auto-apply --limit=1
```

A run stops, recording nothing, when the API cannot be used at all (no key, a
rate limit, no credit): the same adverts are read on the next run. A fault
with one advert is recorded on that application and the run goes on.

## The templates, and why they are safe to print

The HTML a person uploads is opened by a browser on the server, so it is
treated as hostile:

- `TemplateHtml::clean` removes scripts, frames, forms, `meta`, `link`,
  event attributes, `@import`, and every `src` that is not a plain file name
  or an inline image. Links keep only `http(s)`, `mailto`, `tel` and `#`.
- `TemplateHtml::printable` puts a Content Security Policy first in the
  document (`default-src 'none'`, images and fonts from `data:` only), so
  nothing can be fetched even if something slipped through.
- `ChromePdfRenderer` runs Chrome with every host name mapped to "not found"
  and a throwaway profile folder that is deleted afterwards.

Pictures a template shows (a photo, a QR code) are uploaded separately and
matched by file name; pictures embedded as `data:` are lifted out on upload so
the writer reads a short document. Templates and pictures live on the private
`local` disk under `candidate/{user}/auto-apply`, as do the PDFs of each
application (pruned after `AUTO_APPLY_KEEP_DAYS`, default 120; the row stays).

## The review link

`/auto-apply/{id}` and its send, skip and PDF addresses are signed and expire
after 14 days (`ReviewController::link`). Opening the link sends nothing:
mail scanners follow links, so only the POST behind the Send button emails the
employer.

## Tests

`tests/Feature/AutoApply`, `tests/Unit/AutoApply`. They bind a stand-in writer
and printer (`tests/Feature/AutoApply/Fakes.php`), so nothing calls the API or
needs a browser. Never use a real person's CV as a fixture: this repository is
public.
