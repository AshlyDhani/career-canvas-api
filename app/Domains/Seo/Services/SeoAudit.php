<?php

namespace App\Domains\Seo\Services;

use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\NotFoundHit;
use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Models\SeoRedirect;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Seo\Support\Verification;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The health check on the admin's SEO overview: what is set up, what the
 * search engines are being told, and which content is holding the site back.
 *
 * Every check is a count with a plain-language reason and what to do about it.
 * A check that cannot run (a table missing mid-deploy) is skipped, never fatal.
 */
class SeoAudit
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const BAD = 'bad';

    public const INFO = 'info';

    /** Search engines cut a title off at about this many characters. */
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MAX = 160;

    /** A job advert shorter than this (in characters of markup) tells a searcher next to nothing. */
    public const THIN_JOB = 250;

    public function __construct(
        private readonly SearchEngineNotifier $notifier,
        private readonly SitemapService $sitemaps,
        private readonly SearchConsole $searchConsole,
    ) {}

    /**
     * Setup: is everything a search engine needs in place?
     *
     * @return list<array{label: string, state: string, detail: string}>
     */
    public function setup(): array
    {
        $site = (array) config('seo.site');
        $verified = array_keys(Verification::tags());
        $run = $this->notifier->lastRun();
        $limit = (int) config('seo.indexing.google_daily_limit', 180);

        return [
            [
                'label' => 'Sharing image',
                'state' => filled($site['default_image'] ?? null) ? self::OK : self::WARN,
                'detail' => filled($site['default_image'] ?? null)
                    ? 'Pages without a picture of their own use the default one when shared.'
                    : 'No default sharing image. Links shared on WhatsApp, Facebook and LinkedIn show without a picture. Add one in SEO settings.',
            ],
            [
                'label' => 'Site ownership',
                'state' => $verified !== [] || $this->searchConsole->configured() ? self::OK : self::WARN,
                'detail' => $verified !== []
                    ? 'Verification codes on every page: '.implode(', ', $verified).'.'
                    : ($this->searchConsole->configured()
                        ? 'No verification codes set, but Search Console is connected through the Google key.'
                        : 'No verification codes. Add the Google and Bing codes in SEO settings so their webmaster tools accept the site.'),
            ],
            [
                'label' => 'Bing and others (IndexNow)',
                'state' => $this->notifier->indexNowEnabled() ? self::OK : self::WARN,
                'detail' => $this->notifier->indexNowEnabled()
                    ? 'New and changed job pages are sent to Bing, Yandex and the other IndexNow engines within ten minutes.'
                    : 'Off. Bing only finds new jobs when it next crawls. Create a key in SEO settings to switch it on.',
            ],
            [
                'label' => 'Google job indexing',
                'state' => $this->notifier->googleEnabled() ? self::OK : self::WARN,
                'detail' => $this->notifier->googleEnabled()
                    ? 'New and closed job pages are sent to Google. '.number_format($this->notifier->googleUsedToday()).' of '.number_format($limit).' sent today.'
                    : 'Off. Google finds new jobs from the sitemap, which is slower. Upload the Google key and switch it on in SEO settings.',
            ],
            [
                'label' => 'Last notification run',
                'state' => $run !== null ? self::OK : self::INFO,
                'detail' => $run !== null
                    ? sprintf(
                        '%s: %d new or changed, %d expired, %d removed. Sent %d to IndexNow and %d to Google.',
                        now()->parse((string) $run['at'])->diffForHumans(),
                        (int) ($run['live'] ?? 0), (int) ($run['expired'] ?? 0), (int) ($run['gone'] ?? 0),
                        (int) ($run['indexnow'] ?? 0), (int) ($run['google'] ?? 0),
                    )
                    : 'Nothing sent yet. It runs every ten minutes once IndexNow or Google indexing is on, and needs the server\'s scheduled task (cron).',
            ],
        ];
    }

    /**
     * The sitemaps and how many addresses each lists right now.
     *
     * @return list<array{name: string, url: string, count: ?int}>
     */
    public function sitemaps(): array
    {
        $files = [];
        if (SiteUrl::isServedByThisApp()) {
            $files['sitemap-pages.xml'] = fn (): string => $this->sitemaps->pages();
        }
        foreach (Hubs::slugs() as $hub) {
            $files["sitemap-{$hub}.xml"] = fn (): string => $this->sitemaps->hub($hub);
        }
        $files['sitemap-articles.xml'] = fn (): string => $this->sitemaps->articles();

        $out = [];
        foreach ($files as $name => $build) {
            try {
                // Counting means building the file; a count a few minutes old is as good.
                $count = (int) Cache::remember('seo:audit:count:'.$name, 600, fn (): int => substr_count($build(), '<url>'));
            } catch (Throwable) {
                $count = null;
            }

            $out[] = ['name' => $name, 'url' => SiteUrl::to('/'.$name), 'count' => $count];
        }

        return $out;
    }

    /**
     * Content checks, worst first.
     *
     * @return list<array{key: string, label: string, state: string, count: int, detail: string, where: ?string}>
     */
    public function checks(): array
    {
        $liveJobs = fn () => Job::query()->published();
        $withJobs = fn () => Company::query()->whereHas('jobs', fn ($q) => $q->published());
        $articles = fn () => Article::query()->published();

        $checks = [
            $this->check('jobs_no_company', 'Live jobs with no employer named', self::WARN, 'jobs',
                'Google only shows a job in its jobs box when the employer is named. These pages are indexed as ordinary pages only. Edit the job and pick or add the company.',
                fn (): int => $liveJobs()->where(fn ($q) => $q->whereNull('company_id')->orWhereHas('company', fn ($c) => $c->whereRaw('lower(name) = ?', ['unknown'])))->count()),

            $this->check('jobs_thin', 'Live jobs with a very short advert', self::WARN, 'jobs',
                'Under '.self::THIN_JOB.' characters. Thin pages rank poorly and can drag the rest of the site down. Add the duties, requirements and how to apply, or close the listing.',
                fn (): int => $liveJobs()->whereRaw('length(description) < ?', [self::THIN_JOB])->count()),

            $this->check('companies_no_description', 'Hiring companies with no description', self::WARN, 'companies',
                'A company page with nothing but a job list is thin. Two or three sentences about the employer make it worth ranking for "[company] jobs".',
                fn (): int => $withJobs()->where(fn ($q) => $q->whereNull('description')->orWhere('description', ''))->count()),

            $this->check('companies_no_logo', 'Hiring companies with no logo', self::INFO, 'companies',
                'The logo is the picture Google shows beside a job and the image used when the page is shared.',
                fn (): int => $withJobs()
                    ->where(fn ($q) => $q->whereNull('logo_url')->orWhere('logo_url', ''))
                    ->where(fn ($q) => $q->whereNull('logo')->orWhere('logo', ''))
                    ->count()),

            $this->check('articles_no_description', 'Articles with no description for search', self::BAD, 'articles',
                'No search description and no excerpt, so Google picks its own lines from the page. Open the article and write one (under '.self::DESCRIPTION_MAX.' characters).',
                fn (): int => $articles()
                    ->where(fn ($q) => $q->whereNull('meta_description')->orWhere('meta_description', ''))
                    ->where(fn ($q) => $q->whereNull('excerpt')->orWhere('excerpt', ''))
                    ->count()),

            $this->check('articles_long_title', 'Articles whose title is cut off in search', self::WARN, 'articles',
                'Longer than '.self::TITLE_MAX.' characters. Give the article a shorter "Search title"; the headline on the page can stay as it is.',
                fn (): int => $articles()
                    ->where(fn ($q) => $q
                        ->whereRaw('length(meta_title) > ?', [self::TITLE_MAX])
                        ->orWhere(fn ($w) => $w->where(fn ($n) => $n->whereNull('meta_title')->orWhere('meta_title', ''))->whereRaw('length(title) > ?', [self::TITLE_MAX])))
                    ->count()),

            $this->check('articles_no_image', 'Articles with no picture', self::INFO, 'articles',
                'No cover image and no sharing image. Articles with a picture get more clicks when shared and can appear in Google Discover.',
                fn (): int => $articles()
                    ->where(fn ($q) => $q->whereNull('cover_image_url')->orWhere('cover_image_url', ''))
                    ->where(fn ($q) => $q->whereNull('og_image_url')->orWhere('og_image_url', ''))
                    ->count()),

            $this->check('articles_hidden', 'Published articles hidden from search', self::INFO, 'articles',
                'Marked "Hide from search engines". Fine when meant; worth a look if you expected them to rank.',
                fn (): int => $articles()->where('noindex', true)->count()),

            $this->check('overrides_long', 'Page overrides that are too long', self::WARN, 'overrides',
                'A title over '.self::TITLE_MAX.' characters or a description over '.self::DESCRIPTION_MAX.' is cut off in search results. Shorten them.',
                fn (): int => SeoPage::query()
                    ->where(fn ($q) => $q->whereRaw('length(title) > ?', [self::TITLE_MAX])->orWhereRaw('length(description) > ?', [self::DESCRIPTION_MAX]))
                    ->count()),

            $this->check('overrides_hidden', 'Pages you have hidden from search', self::INFO, 'overrides',
                'Set to "Hide from search engines" under Page overrides. They are also left out of the sitemaps.',
                fn (): int => SeoPage::query()->where('noindex', true)->count()),

            $this->check('broken_links', 'Dead links visited this week', self::WARN, 'broken',
                'Addresses people or search engines asked for that do not exist. Redirect the ones worth keeping to a live page.',
                fn (): int => NotFoundHit::query()->where('last_seen_at', '>=', now()->subDays(7))->count()),

            $this->check('redirect_chains', 'Redirects that lead to another redirect', self::WARN, 'redirects',
                'Each extra hop slows the visitor and loses a little ranking. Point the first redirect straight at the final page.',
                fn (): int => SeoRedirect::query()->where('is_active', true)
                    ->whereIn('to_url', SeoRedirect::query()->where('is_active', true)->select('from_path'))
                    ->count()),
        ];

        $checks = array_values(array_filter($checks));
        $rank = [self::BAD => 0, self::WARN => 1, self::INFO => 2, self::OK => 3];
        usort($checks, fn (array $a, array $b): int => [$rank[$a['state']], -$a['count']] <=> [$rank[$b['state']], -$b['count']]);

        return $checks;
    }

    /**
     * One check. Its severity only counts while something is wrong: a count of
     * zero is a pass.
     *
     * @param  callable(): int  $count
     * @return array{key: string, label: string, state: string, count: int, detail: string, where: ?string}|null
     */
    private function check(string $key, string $label, string $severity, ?string $where, string $detail, callable $count): ?array
    {
        try {
            $found = $count();
        } catch (Throwable) {
            return null;
        }

        return [
            'key' => $key,
            'label' => $label,
            'state' => $found > 0 ? $severity : self::OK,
            'count' => $found,
            'detail' => $detail,
            'where' => $where,
        ];
    }
}
