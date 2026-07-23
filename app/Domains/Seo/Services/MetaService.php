<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Data\SeoJob;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Support\Hub;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Support\Str;

/**
 * Builds the per-page <head> metadata the frontend injects: title, meta
 * description, canonical URL, robots directive and OpenGraph/Twitter cards
 * (docs/BACKEND_PLAN.md §5 / Stream E). Expired jobs and non-indexable articles
 * get `noindex` here — the single source of truth for indexability.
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
            title: $site['name'].' — '.$site['tagline'],
            description: $site['description'],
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
            title: $this->title('Browse Jobs'),
            description: 'Search verified jobs across Zimbabwe, cruise-ship contracts and remote roles open to Zimbabweans. Filter by category, location and type.',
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
            trim(strip_tags($job->description)) ?: "{$job->title} at {$job->company->name}.",
            200,
        );

        return $this->build(
            title: $this->title("{$job->title} at {$job->company->name}"),
            description: $description,
            canonical: SiteUrl::job($job->slug),
            type: 'article',
            image: $job->company->logoUrl,
            // Expired listings must not be indexed (DoD: noindex expired).
            robots: $job->isExpired() ? self::ROBOTS_NOINDEX : self::ROBOTS_INDEX,
            keywords: array_values(array_filter([$job->title, $job->company->name, $where, $job->category, ...$job->tags])),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function hub(Hub $hub): array
    {
        return $this->build(
            title: $this->title($hub->title),
            description: $hub->description,
            canonical: SiteUrl::hub($hub->slug),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function category(Hub $hub, SeoFacet $category): array
    {
        return $this->build(
            title: $this->title("{$category->name} Jobs — {$hub->name}"),
            description: "Browse {$category->jobCount} {$category->name} "
                .Str::plural('job', $category->jobCount)." in {$hub->name}. Updated daily.",
            canonical: SiteUrl::category($hub->slug, $category->slug),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function location(Hub $hub, SeoFacet $location): array
    {
        return $this->build(
            title: $this->title("Jobs in {$location->name} — {$hub->name}"),
            description: "Current vacancies in {$location->name}. {$location->jobCount} live "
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
        return $this->build(
            title: $this->title("{$company->name} — Jobs & Careers"),
            description: "See open roles at {$company->name}. {$company->jobCount} live "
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
            title: $this->title('Career Advice & Guides'),
            description: 'CV tips, interview prep and guides for jobs in Zimbabwe, cruise-ship work and remote careers.',
            canonical: SiteUrl::blog(),
            type: 'website',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function article(Article $article): array
    {
        return $this->build(
            title: $this->title($article->meta_title ?: $article->title),
            description: $article->meta_description ?: (string) $article->excerpt,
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
