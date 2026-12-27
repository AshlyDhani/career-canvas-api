<?php

namespace App\Domains\Seo\Support;

/**
 * Title and description patterns an admin sets per kind of page (SEO settings,
 * "Titles and descriptions"), so thousands of job, category and town pages can
 * be reworded at once.
 *
 * A pattern is plain text with {placeholders}: "{headline} in {location} | {site}".
 * A kind with no pattern keeps the wording built into MetaService, so nothing
 * changes until an admin writes one. Patterns live in config('seo.templates'),
 * filled from the saved settings by SiteSettings.
 */
final class SeoTemplates
{
    /** Placeholders every pattern can use. */
    public const SHARED = [
        'site' => 'the site name',
        'tagline' => 'the site tagline',
        'year' => 'this year',
        'month' => 'this month, in words',
    ];

    /**
     * Kind of page => what the admin sees for it: a label, where the pages
     * are, the built-in wording (shown as the example) and its placeholders.
     *
     * @var array<string, array{label: string, where: string, title: string, description: string, vars: array<string, string>}>
     */
    public const TYPES = [
        'home' => [
            'label' => 'Home page',
            'where' => '/',
            'title' => '{site} | {tagline}',
            'description' => 'The site description above.',
            'vars' => [],
        ],
        'jobs' => [
            'label' => 'All jobs',
            'where' => '/jobs?hub=all',
            'title' => 'Browse Jobs | {site}',
            'description' => 'Search verified jobs across Zimbabwe, cruise-ship contracts and remote roles open to Zimbabweans. Filter by category, location and type.',
            'vars' => [],
        ],
        'hub' => [
            'label' => 'Hub pages',
            'where' => '/zimbabwe, /remote, /cruise-ship',
            'title' => '{heading} | {site}',
            'description' => '{description}',
            'vars' => ['hub' => 'the hub name', 'heading' => 'the hub\'s own title', 'description' => 'the hub\'s own description'],
        ],
        'category' => [
            'label' => 'Category pages',
            'where' => '/zimbabwe/category/...',
            'title' => '{heading} | {site}',
            'description' => 'Browse {phrase}: {vacancies} listed, newest first. Updated daily.',
            'vars' => ['category' => 'the category name', 'hub' => 'the hub name', 'heading' => 'for example "Accounting Jobs in Zimbabwe"', 'phrase' => 'the same in lower case', 'count' => 'number of live jobs', 'vacancies' => 'for example "12 vacancies"'],
        ],
        'location' => [
            'label' => 'Town pages',
            'where' => '/zimbabwe/location/...',
            'title' => '{heading} | {site}',
            'description' => 'Current vacancies in {location}. {vacancies} across all categories.',
            'vars' => ['location' => 'the town name', 'hub' => 'the hub name', 'heading' => 'for example "Jobs in Harare, Zimbabwe"', 'count' => 'number of live jobs', 'vacancies' => 'for example "12 vacancies"'],
        ],
        'company' => [
            'label' => 'Company pages',
            'where' => '/companies/...',
            'title' => '{company} Jobs & Careers | {site}',
            'description' => 'See open roles at {company}. {vacancies} on {site}.',
            'vars' => ['company' => 'the company name', 'count' => 'number of live jobs', 'vacancies' => 'for example "12 vacancies"'],
        ],
        'job' => [
            'label' => 'Job pages',
            'where' => '/jobs/...',
            'title' => '{headline} | {site}',
            'description' => '{excerpt}',
            'vars' => ['title' => 'the job title', 'company' => 'the employer (blank on listings with none)', 'headline' => '"Title at Employer", or the title alone', 'location' => 'the town, or "Remote"', 'category' => 'the job category', 'type' => 'for example "Full-time"', 'excerpt' => 'the first lines of the advert'],
        ],
        'blog' => [
            'label' => 'Blog front page',
            'where' => '/blog',
            'title' => 'Career Advice & Guides | {site}',
            'description' => 'CV tips, interview prep and guides for jobs in Zimbabwe, cruise-ship work and remote careers.',
            'vars' => [],
        ],
        'article' => [
            'label' => 'Blog articles',
            'where' => '/blog/...',
            'title' => '{title} | {site}',
            'description' => '{excerpt}',
            'vars' => ['title' => 'the article title, or its search title when it has one', 'excerpt' => 'the article excerpt, or its search description when it has one'],
        ],
    ];

    /**
     * The admin's pattern for this kind of page with the values filled in, or
     * null when there is none (the caller then uses its built-in wording).
     *
     * @param  array<string, scalar|null>  $vars
     */
    public static function render(string $type, string $field, array $vars = []): ?string
    {
        $pattern = trim((string) config("seo.templates.{$type}.{$field}"));

        if ($pattern === '') {
            return null;
        }

        $vars = array_change_key_case($vars) + self::shared();

        $text = (string) preg_replace_callback(
            '/\{([a-z_]+)\}/i',
            fn (array $match): string => trim((string) ($vars[strtolower($match[1])] ?? '')),
            $pattern,
        );

        $text = self::tidy($text);

        return $text !== '' ? $text : null;
    }

    /** "12 vacancies" / "1 vacancy". */
    public static function vacancies(int $count): string
    {
        return number_format($count).' '.($count === 1 ? 'vacancy' : 'vacancies');
    }

    /** @return array<string, string> */
    private static function shared(): array
    {
        return [
            'site' => (string) config('seo.site.name'),
            'tagline' => (string) config('seo.site.tagline'),
            'year' => now()->format('Y'),
            'month' => now()->format('F'),
        ];
    }

    /** Clean up what an empty placeholder leaves behind: "Driver at  | Site" and the like. */
    private static function tidy(string $text): string
    {
        $text = (string) preg_replace('/\(\s*\)/', '', $text);
        $text = (string) preg_replace('/\s+/', ' ', $text);
        // Two separators with nothing between them become one.
        $text = (string) preg_replace('/(\s[|:·-]\s)(?:[|:·-]\s)+/u', '$1', $text);
        $text = (string) preg_replace('/\s+([,.;:])/', '$1', $text);

        return trim($text, " \t|·-,:");
    }
}
