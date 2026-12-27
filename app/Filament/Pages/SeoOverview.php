<?php

namespace App\Filament\Pages;

use App\Domains\Seo\Services\SeoAudit;
use App\Domains\Seo\Support\Hubs;
use App\Filament\Resources\ArticleResource;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\JobResource;
use App\Filament\Resources\NotFoundResource;
use App\Filament\Resources\SeoPageResource;
use App\Filament\Resources\SeoRedirectResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

/**
 * The SEO overview: one screen that says whether the site is set up for search
 * engines, what they are being sent, and which content needs work (SeoAudit).
 * Every line links to the screen where it is fixed.
 */
class SeoOverview extends Page
{
    protected static ?string $navigationGroup = 'SEO';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'SEO overview';

    protected static ?string $slug = 'seo';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.seo-overview';

    public function getSubheading(): ?string
    {
        return 'Whether search engines can find, read and list the site, and what to fix first.';
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $audit = app(SeoAudit::class);
        $checks = $audit->checks();

        return [
            'setup' => $audit->setup(),
            'sitemaps' => $audit->sitemaps(),
            'problems' => array_values(array_filter($checks, fn (array $check): bool => $check['state'] !== SeoAudit::OK)),
            'passed' => array_values(array_filter($checks, fn (array $check): bool => $check['state'] === SeoAudit::OK)),
            'where' => [
                'jobs' => JobResource::getUrl(),
                'companies' => CompanyResource::getUrl(),
                'articles' => ArticleResource::getUrl(),
                'overrides' => SeoPageResource::getUrl(),
                'broken' => NotFoundResource::getUrl(),
                'redirects' => SeoRedirectResource::getUrl(),
            ],
            'files' => [
                'robots.txt' => url('/robots.txt'),
                'sitemap.xml' => url('/sitemap.xml'),
                'llms.txt' => url('/llms.txt'),
                'feed.rss' => url('/feed.rss'),
            ],
        ];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('recheck')
                ->label('Check again')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    foreach (['sitemap-pages.xml', 'sitemap-articles.xml', ...array_map(fn (string $hub): string => "sitemap-{$hub}.xml", Hubs::slugs())] as $name) {
                        Cache::forget('seo:audit:count:'.$name);
                    }

                    Notification::make()->title('Checked again')->success()->send();
                }),
            Action::make('settings')
                ->label('SEO settings')
                ->icon('heroicon-o-adjustments-horizontal')
                ->url(ManageSeo::getUrl()),
        ];
    }
}
