<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\Faqs;
use App\Domains\Web\Support\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/** Static pages and small text files. */
class PageController extends Controller
{
    private const POLICIES = [
        'privacy' => ['Privacy Policy', 'How :site collects, uses, stores and shares your personal information, and the choices you have over it.'],
        'terms' => ['Terms of Use', 'The terms that apply when you use :site as a job seeker or an employer, including listing accuracy and acceptable use.'],
        'cookies' => ['Cookie Policy', 'What :site and its advertising partner store in your browser, why, and how to switch personalised ads off.'],
    ];

    public function policy(string $policy): View
    {
        [$title, $description] = self::POLICIES[$policy] ?? abort(404);

        return view("pages.policies.{$policy}", [
            'seo' => Seo::page($title, str_replace(':site', config('seo.site.name'), $description), '/'.$policy),
        ]);
    }

    /** What the site is, where its vacancies come from and how it is paid for. */
    public function about(StructuredData $schema): View
    {
        $site = config('seo.site.name');
        $url = SiteUrl::to('/about');

        return view('pages.about', [
            'seo' => Seo::page(
                'About Us',
                "What {$site} is, where its vacancies come from, what we do with each listing, the free tools for job seekers and how the site is paid for.",
                '/about',
                [
                    $schema->breadcrumbList(['Home' => SiteUrl::home(), 'About' => $url]),
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'AboutPage',
                        'name' => 'About '.$site,
                        'url' => $url,
                        'mainEntity' => array_diff_key($schema->organization(), ['@context' => true]),
                    ],
                ],
            ),
        ]);
    }

    /** How to reach the team, by what the message is about. Details come from Site settings. */
    public function contact(StructuredData $schema): View
    {
        $site = config('seo.site.name');
        $url = SiteUrl::to('/contact');
        $phone = preg_replace('/[^\d+]/', '', (string) config('site.contact_phone'));

        return view('pages.contact', [
            'seo' => Seo::page(
                'Contact Us',
                "Contact the {$site} team: report a listing, ask about your account or a CV order, post a job, book advertising or make a privacy request.",
                '/contact',
                [
                    $schema->breadcrumbList(['Home' => SiteUrl::home(), 'Contact' => $url]),
                    [
                        '@context' => 'https://schema.org',
                        '@type' => 'ContactPage',
                        'name' => 'Contact '.$site,
                        'url' => $url,
                        'mainEntity' => array_filter([
                            '@type' => 'Organization',
                            'name' => config('seo.organization.name'),
                            'url' => SiteUrl::home(),
                            'email' => config('site.contact_email') ?: null,
                            'telephone' => $phone ?: null,
                        ]),
                    ],
                ],
            ),
        ]);
    }

    /**
     * The questions page. Its answers (edited in the admin under FAQs) are
     * also the page's FAQPage markup, which needs at least one question.
     */
    public function faq(Faqs $faqs, StructuredData $schema): View
    {
        $answers = $faqs->schema();

        return view('pages.faq', [
            'groups' => $faqs->groups(),
            'seo' => Seo::page(
                'Jobs in Zimbabwe: Frequently Asked Questions',
                'Answers to what job seekers and employers ask most: finding jobs in Zimbabwe, applying safely, CVs, remote work, cruise ship jobs and posting a vacancy.',
                Faqs::PATH,
                [
                    $schema->breadcrumbList(['Home' => SiteUrl::home(), 'FAQs' => SiteUrl::to(Faqs::PATH)]),
                    ...($answers === [] ? [] : [Seo::faq($answers)]),
                ],
            ),
        ]);
    }

    /** ads.txt: authorises Google to sell the site's ad inventory. */
    public function adsTxt(): Response
    {
        $publisher = (string) config('site.adsense.publisher_id');
        abort_if($publisher === '', 404);

        return response(
            '# Authorised digital sellers for '.parse_url((string) config('seo.frontend_url'), PHP_URL_HOST)."\n"
            ."google.com, {$publisher}, DIRECT, f08c47fec0942fa0\n",
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }

    /** RSS 2.0 feed of the newest live jobs, for readers and aggregators. */
    public function feed(): Response
    {
        $jobs = Job::query()->published()->with(['company', 'category'])
            ->orderByDesc('published_at')->orderByDesc('id')->limit(50)->get();

        $x = fn (?string $v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $site = config('seo.site');

        $items = $jobs->map(function (Job $job) use ($x) {
            $title = $job->title.($job->company?->name ? ' at '.$job->company->name : '');
            $summary = str($job->description)->stripTags()->squish()->limit(300)->value();

            return '<item>'
                .'<title>'.$x($title).'</title>'
                .'<link>'.$x(SiteUrl::job($job->slug)).'</link>'
                .'<guid isPermaLink="true">'.$x(SiteUrl::job($job->slug)).'</guid>'
                .($job->published_at ? '<pubDate>'.$job->published_at->toRssString().'</pubDate>' : '')
                .($job->category ? '<category>'.$x($job->category->name).'</category>' : '')
                .'<description>'.$x($summary).'</description>'
                .'</item>';
        })->implode("\n");

        $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            .'<title>'.$x($site['name'].': latest jobs').'</title>'
            .'<link>'.$x(SiteUrl::home()).'</link>'
            .'<description>'.$x($site['description']).'</description>'
            .'<language>en</language>'
            .'<atom:link href="'.$x(SiteUrl::to('/feed.rss')).'" rel="self" type="application/rss+xml"/>'
            ."\n".$items."\n".'</channel></rss>';

        return response($body, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }
}
