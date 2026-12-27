<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Services\JobQuery;
use App\Domains\Seo\Data\SeoFacet;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\CompanyDirectory;
use App\Domains\Web\Support\CompanyJobFacets;
use App\Domains\Web\Support\ListingFilters;
use App\Domains\Web\Support\Seo;
use App\Domains\Web\Support\SiteData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Browse surfaces: the category directory and the employer directory. */
class BrowseController extends Controller
{
    /** Listings per page on a company's own page. */
    public const COMPANY_PER_PAGE = 20;

    public function categories(SiteData $site, StructuredData $schema): View
    {
        $categories = $site->categories();
        $total = (int) $categories->sum('jobs_count');

        return view('pages.categories', [
            'categories' => $categories,
            'total' => $total,
            'seo' => Seo::page(
                'Job Categories',
                'Browse jobs in Zimbabwe by category: technology, finance, healthcare, engineering, mining, education, NGO and more. Updated daily.',
                '/categories',
                [$schema->breadcrumbList(['Home' => SiteUrl::home(), 'Categories' => SiteUrl::to('/categories')])],
            ),
        ]);
    }

    public function companies(Request $request, CompanyDirectory $directory, StructuredData $schema): View
    {
        $data = $directory->page($request);
        $filtered = $data['filters'] !== [];
        $page = $data['companies']->currentPage();

        $seo = Seo::page(
            'Companies Hiring in Zimbabwe'.($page > 1 ? " - Page {$page}" : ''),
            'Employers with open vacancies right now. See who is hiring in Zimbabwe, remotely and on cruise ships, and browse their live roles.',
            '/companies'.($page > 1 ? "?page={$page}" : ''),
            [$schema->breadcrumbList(['Home' => SiteUrl::home(), 'Companies' => SiteUrl::to('/companies')])],
        );
        // Filter combinations are endless: only the plain directory is indexed.
        // A noindex page names no canonical, so the two never contradict.
        if ($filtered) {
            $seo['meta']['robots'] = Seo::NOINDEX;
            $seo['meta']['canonical'] = null;
        }

        return view('pages.companies.index', $data + ['filtered' => $filtered, 'seo' => $seo]);
    }

    public function company(
        Request $request,
        Company $company,
        SiteData $site,
        JobQuery $jobQuery,
        CompanyJobFacets $facets,
        MetaService $meta,
        StructuredData $schema,
    ): View {
        $company->loadCount(['jobs' => fn ($q) => $q->published()]);

        $filters = ListingFilters::from($request, $site, ['q', 'date', 'sort', 'category', 'location', 'type', 'mode']);
        $hub = $facets->hub($company, $request->query('hub'));
        $filtered = $filters !== [] || $hub !== null;

        $query = $jobQuery->build($filters)->where('company_id', $company->id);
        if ($hub !== null) {
            $query->where('hub_id', $hub->id);
        }
        $jobs = $query->paginate(self::COMPANY_PER_PAGE)->withQueryString();

        $page = $jobs->currentPage();
        $head = $meta->company(new SeoFacet($company->slug, $company->name, (int) $company->jobs_count));
        if ($page > 1) {
            $title = str_replace(' | ', " - Page {$page} | ", $head['title']);
            $url = $head['canonical'].'?page='.$page;
            $head = array_replace_recursive($head, [
                'title' => $title,
                'canonical' => $url,
                'open_graph' => ['og:title' => $title, 'og:url' => $url],
                'twitter' => ['twitter:title' => $title],
            ]);
        }

        $bundle = Seo::bundle($head, [
            ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $company->name, 'url' => SiteUrl::company($company->slug)],
            $schema->breadcrumbList([
                'Home' => SiteUrl::home(),
                'Companies' => SiteUrl::to('/companies'),
                $company->name => SiteUrl::company($company->slug),
            ]),
            Seo::jobList($jobs, "Jobs at {$company->name}"),
        ]);
        if ($filtered) {
            // A search or filter result is not a page of its own: keep it out of
            // the index, and name no canonical so the two never contradict.
            $bundle['meta']['robots'] = Seo::NOINDEX;
            $bundle['meta']['canonical'] = null;
        } elseif ($jobs->total() === 0) {
            $bundle['meta']['robots'] = Seo::NOINDEX;
        }

        return view('pages.companies.show', [
            'company' => $company,
            'jobs' => $jobs,
            'filters' => $filters,
            'hub' => $hub,
            'filtered' => $filtered,
            'facets' => $facets->for($company, $filters, $hub),
            'seo' => $bundle,
        ]);
    }
}
