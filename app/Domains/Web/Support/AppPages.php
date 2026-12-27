<?php

namespace App\Domains\Web\Support;

/**
 * The application pages: the sign-in gated employer portal and the
 * CV pages. Each is a static shell, the same HTML for every visitor; what the
 * page shows comes from the JSON API, called from the browser with the
 * visitor's own token. That keeps them cacheable and cookie free like the rest
 * of the site.
 *
 * uri => [view, title, description, robots]. `{token}` segments are read by the
 * page's script from the address bar.
 */
final class AppPages
{
    private const INDEX = 'index, follow';

    private const PRIVATE = 'noindex, nofollow';

    private const PAGES = [
        'employer' => ['pages.employer.index', 'Post a Job in Zimbabwe', 'Create a free employer account, add your company and publish vacancies to :site after a quick review.', self::INDEX],
        'employer/dashboard' => ['pages.employer.dashboard', 'Employer Dashboard', 'Manage your company profile and job postings.', self::PRIVATE],
        'employer/embed' => ['pages.employer.embed', 'Embed Your Jobs', 'Generate a copy-paste snippet that shows your live :site listings on your own website.', Seo::NOINDEX],

        'cv' => ['pages.cv.index', 'Professional CV Writing and Free CV Builder', 'Get a professionally written, ATS-ready CV from Zimbabwean recruiters, or build your own free with the :site CV builder.', self::INDEX],
        'cv/builder' => ['pages.cv.builder', 'Free CV Builder', 'Build a clean, ATS-ready CV in minutes and download it as a PDF. Free for job seekers in Zimbabwe.', self::INDEX],
        'cv/order/{token}' => ['pages.cv.order', 'Your CV Order', 'Track the payment and progress of your CV writing order.', self::PRIVATE],

        'talent' => ['pages.talent.index', 'Register Your CV', 'Add your CV to the :site candidate database so verified employers in Zimbabwe can find you.', self::INDEX],
        'talent/register' => ['pages.talent.register', 'Register Your CV: Free Candidate Profile', 'Create a free candidate profile and let employers across Zimbabwe find you for roles that match your skills.', self::INDEX],

        'alerts/{token}' => ['pages.alerts.manage', 'Manage Your Job Alerts', 'Choose the job categories and cities you want to hear about, how often, or stop your :site job alerts.', self::PRIVATE],
    ];

    /** @return list<string> */
    public static function uris(): array
    {
        return array_keys(self::PAGES);
    }

    /** @return array{view: string, title: string, description: string, robots: string}|null */
    public static function find(string $uri): ?array
    {
        $page = self::PAGES[$uri] ?? null;
        if ($page === null) {
            return null;
        }

        return [
            'view' => $page[0],
            'title' => $page[1],
            'description' => str_replace(':site', (string) config('seo.site.name'), $page[2]),
            'robots' => $page[3],
        ];
    }
}
