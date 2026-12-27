<?php

namespace App\Filament\Support;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Services\PageOverrides;
use App\Domains\Seo\Services\SeoAudit;
use App\Domains\Seo\Support\SiteUrl;
use Closure;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * The "search appearance" fields of one page (title, description, sharing
 * image, hidden from search), with a preview of the result in Google. Shared by
 * the Page overrides screen and the SeoAction button on other lists, so both
 * read and write seo_pages the same way.
 */
final class SeoFields
{
    /**
     * @param  Closure(Get, ?Model): string  $path  the page address the fields are for
     * @return array<int, Component>
     */
    public static function overrides(Closure $path): array
    {
        return [
            Placeholder::make('seo_preview')
                ->label('How it shows in Google')
                ->content(fn (Get $get, ?Model $record): HtmlString => self::preview($get('title'), $get('description'), $path($get, $record)))
                ->columnSpanFull(),
            TextInput::make('title')
                ->label('Search title')
                ->maxLength(255)
                ->live(debounce: 500)
                ->hint(fn (?string $state): string => mb_strlen((string) $state).' / '.SeoAudit::TITLE_MAX)
                ->hintColor(fn (?string $state): string => mb_strlen((string) $state) > SeoAudit::TITLE_MAX ? 'danger' : 'gray')
                ->helperText('Blank keeps the page\'s own title. The site name is added at the end unless you type it yourself.')
                ->columnSpanFull(),
            Textarea::make('description')
                ->label('Search description')
                ->rows(3)
                ->maxLength(500)
                ->live(debounce: 500)
                ->hint(fn (?string $state): string => mb_strlen((string) $state).' / '.SeoAudit::DESCRIPTION_MAX)
                ->hintColor(fn (?string $state): string => mb_strlen((string) $state) > SeoAudit::DESCRIPTION_MAX ? 'danger' : 'gray')
                ->helperText('Blank keeps the page\'s own description. Say what the page offers and why to click.')
                ->columnSpanFull(),
            TextInput::make('image_url')
                ->label('Sharing image link')
                ->url()
                ->maxLength(500)
                ->helperText('The picture shown when the page is shared on WhatsApp, Facebook or LinkedIn. 1200 by 630 pixels suits them all. Blank keeps the page\'s own.')
                ->columnSpanFull(),
            Toggle::make('noindex')
                ->label('Hide from search engines')
                ->helperText('The page stays on the site, but search engines are asked not to list it and it leaves the sitemap.')
                ->columnSpanFull(),
        ];
    }

    /** What is saved for a page, in the shape the fields above are filled with. */
    public static function stored(string $path): array
    {
        $page = SeoPage::query()->where('path', SeoPage::keyFor($path))->first();

        return [
            'title' => $page?->title,
            'description' => $page?->description,
            'image_url' => $page?->image_url,
            'noindex' => (bool) $page?->noindex,
        ];
    }

    /**
     * Save the fields for a page. Everything blank removes the row: the page
     * is back to its own wording.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(string $path, array $data): ?SeoPage
    {
        $path = SeoPage::keyFor($path);
        $page = SeoPage::query()->firstOrNew(['path' => $path]);

        $page->fill([
            'path' => $path,
            'title' => filled($data['title'] ?? null) ? trim((string) $data['title']) : null,
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'image_url' => filled($data['image_url'] ?? null) ? trim((string) $data['image_url']) : null,
            'noindex' => (bool) ($data['noindex'] ?? false),
        ]);

        if ($page->isEmpty()) {
            if ($page->exists) {
                $page->delete();
            }
            $page = null;
        } else {
            $page->save();
        }

        if (($admin = auth()->user()) !== null) {
            app(AdminAudit::class)->record($admin, 'update_seo_page', $page, metadata: ['path' => $path, 'cleared' => $page === null]);
        }

        return $page;
    }

    /** A search result as Google draws it, from what is typed so far. */
    public static function preview(?string $title, ?string $description, string $path): HtmlString
    {
        $overrides = app(PageOverrides::class);
        $muted = 'color: rgb(var(--gray-500)); font-style: italic;';

        $titleHtml = filled($title)
            ? e(str($overrides->fullTitle(trim((string) $title)))->limit(SeoAudit::TITLE_MAX + 8)->value())
            : '<span style="'.$muted.'">The page\'s own title</span>';
        $descriptionHtml = filled($description)
            ? e(str(trim((string) $description))->limit(SeoAudit::DESCRIPTION_MAX + 5)->value())
            : '<span style="'.$muted.'">The page\'s own description</span>';

        return new HtmlString(
            '<div style="max-width: 40rem; padding: 0.75rem 1rem; border: 1px solid rgba(var(--gray-500), 0.25); border-radius: 0.75rem; display: grid; gap: 0.15rem;">'
            .'<div style="font-size: 0.75rem; color: rgb(var(--gray-500)); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">'.e(SiteUrl::to($path)).'</div>'
            .'<div style="font-size: 1.125rem; line-height: 1.4; color: rgb(var(--primary-600)); font-weight: 500;">'.$titleHtml.'</div>'
            .'<div style="font-size: 0.875rem; line-height: 1.45;">'.$descriptionHtml.'</div>'
            .'</div>'
        );
    }
}
