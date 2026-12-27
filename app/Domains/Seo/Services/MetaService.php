<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Data\SeoJob;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Support\Hub;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SeoTemplates;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Support\Str;

/**
 * Builds the per-page <head> metadata the frontend injects: title, meta
 * description, canonical URL, robots directive and OpenGraph/Twitter cards
 * (docs/BACKEND_PLAN.md §5 / Stream E). This is the single source of truth for
 * indexability: a closed job stays `index, follow` for as long as its page is on
 * the site (the retention window), and only withdrawn or purge-due jobs and
 * non-indexable articles get `noindex`.
 *
 * The wording of each kind of page is built in here. An admin can replace it
 * with a pattern of their own (SeoTemplates); a kind with no pattern keeps the
 * built-in wording.
 */
final class MetaService
{
    public const ROBOTS_INDEX = 'index, follow';

    public const ROBOTS_NOINDEX = 'noindex, follow';

    /**
     * @return array<string, mixed>
     */
    public function home(): array
    {
        $site = config('seo.site');

        return $this->build(
            title: SeoTemplates::render('home', 'title') ?? $site['name'].' | '.$site['tagline'],
            description: SeoTemplates::render('home', 'description') ?? $site['description'],
            canonical: SiteUrl::home(),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jobsIndex(): array
    {
        return $this->build(
            title: SeoTemplates::render('jobs', 'title') ?? $this->title('Browse Jobs'),
            description: SeoTemplates::render('jobs', 'description')
                ?? 'Search verified jobs across Zimbabwe, cruise-ship contracts and remote roles open to Zimbabweans. Filter by category, location and type.',
            canonical: SiteUrl::jobs(),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function job(SeoJob $job): array
    {
        $where = $job->isRemote ? 'Remote' : ($job->locationLocality ?? 'Zimbabwe');
        $description = Str::limit(
            trim(strip_tags($job->description)) ?: $this->jobHeadline($job).'.',
            200,
        );

        $vars = [
            'title' => $job->title,
            'company' => $this->knownEmployer($job),
            'headline' => $this->jobHeadline($job),
            'location' => $where,
            'category' => $job->category,
            'type' => $job->employmentType,
            'excerpt' => $description,
        ];

        return $this->build(
            title: SeoTemplates::render('job', 'title', $vars) ?? $this->title($this->jobHeadline($job)),
            description: SeoTemplates::render('job', 'description', $vars) ?? $description,
            canonical: SiteUrl::job($job->slug),
            type: 'article',
            image: $job->company->logoUrl,
            // A closed job keeps its page (and its search traffic) for the whole
            // retention window; only a page that no longer resolves is noindex.
            robots: $job->isIndexable() ? self::ROBOTS_INDEX : self::ROBOTS_NOINDEX,
            keywords: array_values(array_filter([$job->title, $this->knownEmployer($job), $where, $job->category, ...$job->tags])),
        );
    }

    /** Aggregated listings often have no employer; never print "at Unknown". */
    private function knownEmployer(SeoJob $job): ?string
    {
        $name = trim($job->company->name);

        return $name === '' || strcasecmp($name, 'Unknown') === 0 ? null : $name;
    }

    private function jobHeadline(SeoJob $job): string
    {
        $employer = $this->knownEmployer($job);

        return $employer === null ? $job->title : "{$job->title} at {$employer}";
    }

    /**
     * @return array<string, mixed>
     */
    public function hub(Hub $hub): array
    {
        $vars = ['hub' => $hub->name, 'heading' => $hub->title, 'description' => $hub->description];

        return $this->build(
            title: SeoTemplates::render('hub', 'title', $vars) ?? $this->title($hub->title),
            description: SeoTemplates::render('hub', 'description', $vars) ?? $hub->description,
            canonical: SiteUrl::hub($hub->slug),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function category(Hub $hub, SeoFacet $category): array
    {
        $vars = [
            'category' => $category->name,
            'hub' => $hub->name,
            'heading' => $hub->jobsOf($category->name, titleCase: true),
            'phrase' => $hub->jobsOf($category->name),
            'count' => $category->jobCount,
            'vacancies' => SeoTemplates::vacancies($category->jobCount),
        ];

        return $this->build(
            title: SeoTemplates::render('category', 'title', $vars) ?? $this->title($hub->jobsOf($category->name, titleCase: true)),
            description: SeoTemplates::render('category', 'description', $vars)
                ?? 'Browse '.$hub->jobsOf($category->name).": {$category->jobCount} "
                .Str::plural('vacancy', $category->jobCount).' listed, newest first. Updated daily.',
            canonical: SiteUrl::category($hub->slug, $category->slug),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function location(Hub $hub, SeoFacet $location): array
    {
        $heading = $hub->slug === Hubs::ZIMBABWE ? "Jobs in {$location->name}, {$hub->name}" : $hub->jobsIn($location->name, titleCase: true);
        $vars = [
            'location' => $location->name,
            'hub' => $hub->name,
            'heading' => $heading,
            'count' => $location->jobCount,
            'vacancies' => SeoTemplates::vacancies($location->jobCount),
        ];

        return $this->build(
            title: SeoTemplates::render('location', 'title', $vars) ?? $this->title($heading),
            description: SeoTemplates::render('location', 'description', $vars)
                ?? "Current vacancies in {$location->name}. {$location->jobCount} live "
                .Str::plural('opening', $location->jobCount).' across all categories.',
            canonical: SiteUrl::location($hub->slug, $location->slug),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function company(SeoFacet $company): array
    {
        $vars = ['company' => $company->name, 'count' => $company->jobCount, 'vacancies' => SeoTemplates::vacancies($company->jobCount)];

        return $this->build(
            title: SeoTemplates::render('company', 'title', $vars) ?? $this->title("{$company->name} Jobs & Careers"),
            description: SeoTemplates::render('company', 'description', $vars)
                ?? "See open roles at {$company->name}. {$company->jobCount} live "
                .Str::plural('vacancy', $company->jobCount).' on '.config('seo.site.name').'.',
            canonical: SiteUrl::company($company->slug),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function blogIndex(): array
    {
        return $this->build(
            title: SeoTemplates::render('blog', 'title') ?? $this->title('Career Advice & Guides'),
            description: SeoTemplates::render('blog', 'description')
                ?? 'CV tips, interview prep and guides for jobs in Zimbabwe, cruise-ship work and remote careers.',
            canonical: SiteUrl::blog(),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function article(Article $article): array
    {
        $vars = [
            'title' => $article->meta_title ?: $article->title,
            'excerpt' => $article->meta_description ?: (string) $article->excerpt,
        ];

        return $this->build(
            title: SeoTemplates::render('article', 'title', $vars) ?? $this->title($article->meta_title ?: $article->title),
            description: SeoTemplates::render('article', 'description', $vars) ?? ($article->meta_description ?: (string) $article->excerpt),
            canonical: SiteUrl::article($article->slug),
            type: 'article',
            image: $article->og_image_url ?: $article->cover_image_url,
            robots: $article->isIndexable() ? self::ROBOTS_INDEX : self::ROBOTS_NOINDEX,
        );
    }

    /**
     * Assemble the shared meta shape (snake_case per docs/API.md).
     *
     * @param  list<string>  $keywords
     * @return array<string, mixed>
     */
    private function build(
        string $title,
        string $description,
        string $canonical,
        string $type = 'website',
        ?string $image = null,
        string $robots = self::ROBOTS_INDEX,
        array $keywords = [],
    ): array {
        $site = config('seo.site');
        $image = $image ?: ($site['default_image'] ?: null);

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $robots,
            'keywords' => $keywords,
            'open_graph' => array_filter([
                'og:type' => $type,
                'og:site_name' => $site['name'],
                'og:title' => $title,
                'og:description' => $description,
                'og:url' => $canonical,
                'og:locale' => $site['locale'],
                'og:image' => $image,
            ], fn ($v): bool => $v !== null && $v !== ''),
            'twitter' => array_filter([
                'twitter:card' => $image ? 'summary_large_image' : 'summary',
                'twitter:site' => $site['twitter'],
                'twitter:title' => $title,
                'twitter:description' => $description,
                'twitter:image' => $image,
            ], fn ($v): bool => $v !== null && $v !== ''),
        ];
    }

    private function title(string $page): string
    {
        return $page.' | '.config('seo.site.name');
    }
}
