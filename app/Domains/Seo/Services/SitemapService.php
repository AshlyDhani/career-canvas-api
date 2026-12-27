<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Data\SeoJob;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SiteUrl;
use Carbon\CarbonInterface;

/**
 * Generates the XML sitemaps, robots.txt and llms.txt (docs/BACKEND_PLAN.md §5
 * / Stream E DoD). The sitemap INDEX points at per-hub job sitemaps + an article
 * sitemap; each <url> links a public frontend page. Closed jobs stay listed for
 * as long as their page is on the site (the 90-day retention window), at a low
 * priority; once purged they drop out.
 *
 * Child sitemaps are served by this API (config seo.api_url); the pages they
 * list live on the public frontend (config seo.frontend_url).
 *
 * A page an admin hid from search engines (PageOverrides) is left out of every
 * sitemap, and robots.txt carries the lines they added in SEO settings.
 */
final class SitemapService
{
    /** Crawlers that collect pages to train AI models, not to send visitors. */
    public const AI_CRAWLERS = [
        'GPTBot', 'Google-Extended', 'CCBot', 'ClaudeBot', 'anthropic-ai',
        'Applebot-Extended', 'Bytespider', 'meta-externalagent', 'cohere-ai',
    ];

    public function __construct(private readonly JobDataSource $jobs) {}

    /**
     * Sitemap index: the site-wide pages (when this app serves them), one
     * <sitemap> per hub, plus the articles sitemap.
     */
    public function index(): string
    {
        $entries = [];
        if (SiteUrl::isServedByThisApp()) {
            $entries[] = $this->sitemapNode($this->publicSitemapUrl('sitemap-pages.xml'));
        }
        foreach (Hubs::slugs() as $hub) {
            $entries[] = $this->sitemapNode($this->publicSitemapUrl("sitemap-{$hub}.xml"));
        }
        $entries[] = $this->sitemapNode($this->publicSitemapUrl('sitemap-articles.xml'), $this->latestArticleTimestamp());

        return $this->document(
            'sitemapindex',
            "\n".implode("\n", $entries)."\n",
        );
    }

    /**
     * Site-wide pages of the Blade website: home, the browse pages and the
     * candidate and employer tools.
     */
    public function pages(): string
    {
        $urls = [
            $this->url(SiteUrl::home(), changefreq: 'daily', priority: '1.0'),
            $this->url(SiteUrl::to('/categories'), changefreq: 'daily', priority: '0.7'),
            $this->url(SiteUrl::to('/companies'), changefreq: 'daily', priority: '0.6'),
            $this->url(SiteUrl::to('/faq'), changefreq: 'weekly', priority: '0.6'),
            $this->url(SiteUrl::to('/about'), changefreq: 'monthly', priority: '0.5'),
            $this->url(SiteUrl::to('/contact'), changefreq: 'monthly', priority: '0.5'),
        ];

        // The tools: CV builder, CV writing, candidate registration, employer sign-up, advertising.
        foreach (['/cv/builder', '/cv', '/talent/register', '/talent', '/employer', '/advertise'] as $path) {
            $urls[] = $this->url(SiteUrl::to($path), changefreq: 'monthly', priority: '0.6');
        }

        // The job listing is not here on purpose: /jobs is the same page as
        // /zimbabwe, and every hub, category and town page is in its hub's sitemap.

        return $this->urlset($urls);
    }

    /**
     * Per-hub sitemap: hub landing + category/location/company facet pages +
     * every live job in that hub, then the closed jobs still on the site.
     */
    public function hub(string $hub): string
    {
        if (! Hubs::exists($hub)) {
            return $this->urlset([]);
        }

        $urls = [];
        $urls[] = $this->url(SiteUrl::hub($hub), changefreq: 'daily', priority: '0.9');

        foreach ($this->jobs->categoriesForHub($hub) as $facet) {
            $urls[] = $this->url(SiteUrl::category($hub, $facet->slug), changefreq: 'daily', priority: '0.7');
        }
        foreach ($this->jobs->locationsForHub($hub) as $facet) {
            $urls[] = $this->url(SiteUrl::location($hub, $facet->slug), changefreq: 'daily', priority: '0.6');
        }
        foreach ($this->jobs->companies($hub) as $facet) {
            $urls[] = $this->url(SiteUrl::company($facet->slug), changefreq: 'weekly', priority: '0.5');
        }
        $max = (int) config('seo.sitemap.max_urls', 50000);

        foreach ($this->jobs->forHub($hub, $max) as $job) {
            $urls[] = $this->jobUrl($job);
        }

        // Closed listings keep their pages (and their search traffic) until purged.
        foreach ($this->jobs->closedForHub($hub, max(0, $max - count($urls))) as $job) {
            $urls[] = $this->url(
                SiteUrl::job($job->slug),
                lastmod: $job->updatedAt ?? $job->validThrough,
                changefreq: 'monthly',
                priority: '0.3',
            );
        }

        return $this->urlset($urls);
    }

    /**
     * Article sitemap: blog index + every published, indexable article.
     */
    public function articles(): string
    {
        $urls = [$this->url(SiteUrl::blog(), changefreq: 'weekly', priority: '0.6')];

        Article::query()->published()->orderByDesc('published_at')
            ->get(['slug', 'noindex', 'status', 'published_at', 'updated_at'])
            ->each(function (Article $article) use (&$urls): void {
                if (! $article->isIndexable()) {
                    return;
                }
                $urls[] = $this->url(
                    SiteUrl::article($article->slug),
                    lastmod: $article->updated_at ?? $article->published_at,
                    changefreq: 'monthly',
                    priority: '0.6',
                );
            });

        return $this->urlset($urls);
    }

    /**
     * robots.txt - allow crawling, disallow the API surface, point at the index.
     */
    public function robotsTxt(): string
    {
        $sitemap = $this->publicSitemapUrl('sitemap.xml');

        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /api/',
            'Disallow: /dashboard/',
            'Disallow: /account/',
            'Disallow: /admin',
            'Disallow: /employer/',
            'Disallow: /embed/',
            'Disallow: /go/',
            '',
        ];

        if (filter_var(config('seo.robots.block_ai'), FILTER_VALIDATE_BOOLEAN)) {
            foreach (self::AI_CRAWLERS as $agent) {
                $lines[] = "User-agent: {$agent}";
            }
            $lines[] = 'Disallow: /';
            $lines[] = '';
        }

        // Lines an admin added in SEO settings, as they typed them.
        $extra = trim(str_replace(["\r\n", "\r"], "\n", (string) config('seo.robots.extra')));
        if ($extra !== '') {
            array_push($lines, ...explode("\n", $extra));
            $lines[] = '';
        }

        $lines[] = "Sitemap: {$sitemap}";
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * llms.txt - a concise, link-first map of the site for LLM crawlers
     * (https://llmstxt.org). Lists the hubs and the latest guides.
     */
    public function llmsTxt(): string
    {
        $site = config('seo.site');

        $lines = [];
        $lines[] = '# '.$site['name'];
        $lines[] = '';
        $lines[] = '> '.$site['description'];
        $lines[] = '';
        $lines[] = $site['tagline'];
        $lines[] = '';
        $lines[] = '## Job Hubs';
        $lines[] = '';
        foreach (Hubs::all() as $hub) {
            $lines[] = "- [{$hub->title}](".SiteUrl::hub($hub->slug).'): '.$hub->description;
        }
        $lines[] = '';
        $lines[] = '## Help';
        $lines[] = '';
        $lines[] = '- [Frequently asked questions]('.SiteUrl::to('/faq').'): finding jobs in Zimbabwe, applying safely, CVs, remote and cruise ship work, posting a vacancy';
        $lines[] = '- [About]('.SiteUrl::to('/about').'): what the site is, where its vacancies come from and how it is paid for';
        $lines[] = '- [Contact]('.SiteUrl::to('/contact').'): report a listing, employer and advertising enquiries, privacy requests';
        $lines[] = '';
        $lines[] = '## Guides';
        $lines[] = '';

        $articles = Article::query()->published()->latest('published_at')->limit(25)->get();
        if ($articles->isEmpty()) {
            $lines[] = '- [Career advice & guides]('.SiteUrl::blog().')';
        } else {
            foreach ($articles as $article) {
                if (! $article->isIndexable()) {
                    continue;
                }
                $summary = $article->excerpt ? ': '.trim($article->excerpt) : '';
                $lines[] = "- [{$article->title}](".SiteUrl::article($article->slug).')'.$summary;
            }
        }
        $lines[] = '';

        return implode("\n", $lines);
    }

    // --- XML helpers -------------------------------------------------------

    private function jobUrl(SeoJob $job): string
    {
        return $this->url(
            SiteUrl::job($job->slug),
            lastmod: $job->updatedAt ?? $job->datePosted,
            changefreq: 'daily',
            priority: '0.8',
        );
    }

    private function url(string $loc, ?CarbonInterface $lastmod = null, string $changefreq = 'weekly', string $priority = '0.5'): string
    {
        // Hidden from search engines by an admin: it has no place in a sitemap.
        if (app(PageOverrides::class)->hidden($loc)) {
            return '';
        }

        $parts = ['    <loc>'.$this->esc($loc).'</loc>'];
        if ($lastmod !== null) {
            $parts[] = '    <lastmod>'.$lastmod->toIso8601String().'</lastmod>';
        }
        $parts[] = '    <changefreq>'.$changefreq.'</changefreq>';
        $parts[] = '    <priority>'.$priority.'</priority>';

        return "  <url>\n".implode("\n", $parts)."\n  </url>";
    }

    private function sitemapNode(string $loc, ?CarbonInterface $lastmod = null): string
    {
        $parts = ['    <loc>'.$this->esc($loc).'</loc>'];
        if ($lastmod !== null) {
            $parts[] = '    <lastmod>'.$lastmod->toIso8601String().'</lastmod>';
        }

        return "  <sitemap>\n".implode("\n", $parts)."\n  </sitemap>";
    }

    /**
     * @param  list<string>  $urls
     */
    private function urlset(array $urls): string
    {
        $urls = array_values(array_filter($urls, fn (string $url): bool => $url !== ''));

        return $this->document(
            'urlset',
            $urls === [] ? '' : "\n".implode("\n", $urls)."\n",
        );
    }

    private function document(string $root, string $body): string
    {
        $ns = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            ."<{$root} {$ns}>".$body."</{$root}>\n";
    }

    /**
     * Sitemaps are advertised on the PUBLIC origin. A sitemap index may only
     * reference children on its own host, and crawlers read robots.txt from the
     * site, not the API; the frontend proxies each file from /api/seo/.
     */
    private function publicSitemapUrl(string $file): string
    {
        return rtrim((string) config('seo.frontend_url'), '/').'/'.$file;
    }

    private function latestArticleTimestamp(): ?CarbonInterface
    {
        /** @var Article|null $latest */
        $latest = Article::query()->published()->latest('updated_at')->first();

        return $latest?->updated_at;
    }

    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
