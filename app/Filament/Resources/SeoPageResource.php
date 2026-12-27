<?php

namespace App\Filament\Resources;

use App\Domains\Jobs\Models\Category;
use App\Domains\Seo\Models\SeoPage;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SeoPath;
use App\Domains\Web\Support\AppPages;
use App\Filament\Resources\SeoPageResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\SeoFields;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

/**
 * Page overrides: the title, description, sharing image and visibility of any
 * one public page, where an admin wants other words than the built-in ones.
 *
 * A page is named by its address. Jobs, companies, hubs, categories and towns
 * also have a "Search appearance" button in their own lists (SeoAction), which
 * edits the same rows; articles keep their own search fields.
 */
class SeoPageResource extends Resource
{
    protected static ?string $model = SeoPage::class;

    protected static ?string $navigationGroup = 'SEO';

    protected static ?string $navigationIcon = 'heroicon-o-document-magnifying-glass';

    protected static ?string $navigationLabel = 'Page overrides';

    protected static ?string $modelLabel = 'page override';

    protected static ?string $slug = 'seo/pages';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'path';

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\TextInput::make('path')
                ->label('Page address')
                ->required()
                ->maxLength(255)
                ->placeholder('/zimbabwe/category/accounting-finance')
                ->datalist(fn (): array => self::knownPaths())
                ->live(onBlur: true)
                ->afterStateUpdated(fn (Forms\Set $set, ?string $state) => $set('path', filled($state) ? SeoPage::keyFor($state) : $state))
                ->rule(fn (?SeoPage $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $path = SeoPage::keyFor((string) $value);

                    if (SeoPath::reserved($path)) {
                        $fail('That address is not a public page of the site.');
                    } elseif (SeoPage::query()->where('path', $path)->when($record?->exists, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('This page already has an override. Edit that one.');
                    }
                })
                ->helperText('The part after the domain, starting with a slash. Paste a full link and the address is taken from it. Start typing for the main pages.'),
            ...SeoFields::overrides(fn (Get $get): string => SeoPage::keyFor($get('path'))),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('No page overrides yet')
            ->emptyStateDescription('Every page writes its own title and description. Add an override to say something else for one page, or to hide it from search engines.')
            ->columns([
                Tables\Columns\TextColumn::make('path')
                    ->label('Page')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('title')
                    ->label('Search title')
                    ->placeholder('Page\'s own')
                    ->limit(50)
                    ->searchable(),
                Tables\Columns\TextColumn::make('description')
                    ->label('Search description')
                    ->placeholder('Page\'s own')
                    ->limit(60)
                    ->toggleable(),
                Tables\Columns\IconColumn::make('image_url')
                    ->label('Image')
                    ->boolean()
                    ->state(fn (SeoPage $record): bool => filled($record->image_url))
                    ->toggleable(),
                Tables\Columns\IconColumn::make('noindex')
                    ->label('Hidden from search')
                    ->boolean()
                    ->trueColor('warning'),
                Tables\Columns\TextColumn::make('updated_at')->label('Changed')->since()->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('noindex')->label('Hidden from search'),
            ])
            ->actions([
                Admin::viewOnSite(fn (SeoPage $record): string => url($record->path)),
                Tables\Actions\EditAction::make()->modalWidth('2xl'),
                Tables\Actions\DeleteAction::make()
                    ->modalHeading('Remove this override')
                    ->modalDescription('The page goes back to its own title and description, and shows in search engines again.'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Addresses offered while typing: the fixed pages, the hubs and every
     * hub's category pages.
     *
     * @return list<string>
     */
    public static function knownPaths(): array
    {
        $paths = ['/', '/categories', '/companies', '/blog', '/faq', '/about', '/contact', '/advertise', '/privacy', '/terms', '/cookies'];

        foreach (AppPages::uris() as $uri) {
            if (! str_contains($uri, '{') && str_starts_with((string) (AppPages::find($uri)['robots'] ?? ''), 'index')) {
                $paths[] = '/'.$uri;
            }
        }

        try {
            $categories = Category::query()->orderBy('name')->pluck('slug');
        } catch (Throwable) {
            $categories = collect();
        }

        foreach (Hubs::slugs() as $hub) {
            $paths[] = '/'.$hub;
            foreach ($categories as $slug) {
                $paths[] = "/{$hub}/category/{$slug}";
            }
        }

        return array_values(array_unique($paths));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSeoPages::route('/'),
        ];
    }
}
