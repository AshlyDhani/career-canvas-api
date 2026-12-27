<?php

namespace App\Filament\Resources;

use App\Domains\Seo\Models\SeoRedirect;
use App\Domains\Seo\Support\SeoPath;
use App\Filament\Resources\SeoRedirectResource\Pages;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Redirects: an old address that forwards to a new one, so a page that moved
 * or was removed keeps its visitors and its place in search results.
 *
 * Applied to every request by ApplyRedirects. The panels and the API can never
 * be redirected, so a mistake here cannot lock anyone out.
 */
class SeoRedirectResource extends Resource
{
    protected static ?string $model = SeoRedirect::class;

    protected static ?string $navigationGroup = 'SEO';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-uturn-right';

    protected static ?string $navigationLabel = 'Redirects';

    protected static ?string $modelLabel = 'redirect';

    protected static ?string $slug = 'seo/redirects';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'from_path';

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema(self::fields());
    }

    /**
     * The redirect fields. Also used by the "Redirect" button on the Broken
     * links list, with the old address already filled in.
     *
     * @return array<int, Forms\Components\Component>
     */
    public static function fields(bool $withFrom = true): array
    {
        return [
            ...($withFrom ? [
                Forms\Components\TextInput::make('from_path')
                    ->label('Old address')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('/old-page')
                    ->rule(fn (?SeoRedirect $record, Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record, $get): void {
                        $from = SeoRedirect::keyFor((string) $value);

                        if ($from === '/' || $from === '/*') {
                            $fail('The home page cannot be redirected.');
                        } elseif (SeoPath::reserved($from)) {
                            $fail('The admin, the account areas and the API cannot be redirected.');
                        } elseif (SeoRedirect::query()->where('from_path', $from)->when($record?->exists, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                            $fail('There is already a redirect from this address. Edit that one.');
                        } elseif (filled($get('to_url')) && SeoPath::normalize((string) $get('to_url')) === $from && preg_match('#^https?://#i', (string) $get('to_url')) !== 1) {
                            $fail('The old and the new address are the same.');
                        }
                    })
                    ->helperText('The part after the domain. Paste a full link and the address is taken from it. End with /* to cover every address under it, for example /old-blog/*.'),
            ] : []),
            Forms\Components\Select::make('status_code')
                ->label('What happened to the page')
                ->options(SeoRedirect::CODES)
                ->default(301)
                ->required()
                ->selectablePlaceholder(false)
                ->native(false)
                ->live()
                ->helperText('"Moved for good" passes the old page\'s ranking on to the new one. "Removed" tells search engines to drop it.'),
            Forms\Components\TextInput::make('to_url')
                ->label('New address')
                ->maxLength(1000)
                ->placeholder('/zimbabwe')
                ->visible(fn (Get $get): bool => (int) $get('status_code') !== 410)
                ->required(fn (Get $get): bool => (int) $get('status_code') !== 410)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    $value = trim((string) $value);

                    if (preg_match('#^https?://#i', $value) === 1 ? ! filter_var($value, FILTER_VALIDATE_URL) : ! str_starts_with($value, '/')) {
                        $fail('Enter an address on this site starting with a slash (/zimbabwe), or a full link to another site.');
                    }
                })
                ->helperText('An address on this site (/zimbabwe/category/mining), or a full link to another site.'),
            Forms\Components\Toggle::make('is_active')
                ->label('Switched on')
                ->default(true),
            Forms\Components\TextInput::make('note')
                ->maxLength(255)
                ->helperText('Optional. Why this redirect exists, for whoever reads the list later.'),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No redirects yet')
            ->emptyStateDescription('Add one when a page moves or is removed. The Broken links list shows which dead addresses people still visit.')
            ->columns([
                Tables\Columns\TextColumn::make('from_path')
                    ->label('Old address')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('to_url')
                    ->label('New address')
                    ->placeholder('Removed')
                    ->searchable()
                    ->limit(60),
                Tables\Columns\TextColumn::make('status_code')
                    ->label('Kind')
                    ->badge()
                    ->color(fn (int $state): string => match ($state) {
                        301 => 'success',
                        410 => 'danger',
                        default => 'warning',
                    })
                    ->sortable(),
                Tables\Columns\TextColumn::make('hits')->label('Visits forwarded')->numeric()->sortable(),
                Tables\Columns\TextColumn::make('last_hit_at')->label('Last used')->since()->placeholder('Never')->sortable(),
                Tables\Columns\ToggleColumn::make('is_active')->label('On'),
                Tables\Columns\TextColumn::make('note')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status_code')->label('Kind')->options(SeoRedirect::CODES),
                Tables\Filters\TernaryFilter::make('is_active')->label('Switched on'),
            ])
            ->actions([
                Tables\Actions\Action::make('try')
                    ->label('Try it')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Open the old address')
                    ->visible(fn (SeoRedirect $record): bool => ! str_ends_with($record->from_path, '/*'))
                    ->url(fn (SeoRedirect $record): string => url($record->from_path), shouldOpenInNewTab: true),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSeoRedirects::route('/'),
        ];
    }
}
