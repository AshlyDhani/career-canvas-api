<?php

namespace App\Domains\Web\Http\Controllers;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\StructuredData;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Web\Support\ArticleBody;
use App\Domains\Web\Support\Seo;
use App\Domains\Web\Support\SiteData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class BlogController extends Controller
{
    public function index(Request $request, MetaService $meta, StructuredData $schema): View
    {
        $categories = ArticleCategory::query()->orderBy('sort_order')->orderBy('name')->get();
        $active = $categories->firstWhere('slug', $request->query('category'));

        $articles = Article::query()
            ->published()
            ->with('category')
            ->when($active, fn ($q) => $q->where('article_category_id', $active->id))
            ->latest('published_at')
            ->latest('id')
            ->paginate(13)
            ->withQueryString();

        return view('pages.blog.index', [
            'articles' => $articles,
            'categories' => $categories,
            'active' => $active,
            'seo' => Seo::bundle($meta->blogIndex(), [
                $schema->breadcrumbList(['Home' => SiteUrl::home(), 'Blog' => SiteUrl::blog()]),
            ]),
        ]);
    }

    /** How many of the newest jobs the article's sidebar lists. */
    private const SIDEBAR_JOBS = 5;

    public function show(string $slug, SiteData $site, MetaService $meta, StructuredData $schema): View
    {
        $article = Article::query()->published()->with('category')->where('slug', $slug)->firstOrFail();

        // The sidebar's newest jobs: from the hub the article is about, or the local one.
        $hub = $site->hubs()->firstWhere('slug', $article->hub ?: JobsController::DEFAULT_HUB);
        $jobs = $hub === null ? collect() : Job::query()
            ->published()
            ->where('hub_id', $hub->id)
            ->with('company')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(self::SIDEBAR_JOBS)
            ->get();

        $more = Article::query()
            ->published()
            ->whereKeyNot($article->id)
            ->latest('published_at')
            ->limit(3)
            ->get();

        return view('pages.blog.show', [
            'article' => $article,
            'body' => ArticleBody::read($article->body),
            'more' => $more,
            'jobs' => $jobs,
            'jobsHub' => $hub,
            'topics' => ArticleCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'seo' => Seo::bundle($meta->article($article), [
                $schema->article($article),
                $schema->breadcrumbList([
                    'Home' => SiteUrl::home(),
                    'Blog' => SiteUrl::blog(),
                    $article->title => SiteUrl::article($article->slug),
                ]),
            ]),
        ]);
    }
}
