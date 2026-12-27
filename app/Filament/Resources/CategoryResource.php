<?php

namespace App\Filament\Resources;

use App\Domains\Jobs\Models\Category;
use App\Filament\Resources\CategoryResource\Pages;
use App\Filament\Support\Admin;
use App\Filament\Support\SeoAction;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The fixed job categories. The list itself lives in code
 * (App\Domains\Jobs\Support\CategoryTaxonomy): name, short blurb and order are
 * written back from there whenever jobs are re-filed, so only the long
 * description is editable here and categories cannot be added or removed.
 */
class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $navigationGroup = 'Jobs';

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Category')
                ->description('The category list is fixed so every job lands in one clear place. Name, blurb and order come from the code and are restored whenever jobs are re-filed, so they are locked here. To add, rename or merge a category, change CategoryTaxonomy and run "php artisan jobs:recategorize".')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('name')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('slug')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('blurb')->disabled()->dehydrated(false)->columnSpanFull(),
                    Forms\Components\Textarea::make('description')
                        ->label('Page description')
                        ->rows(5)
                        ->maxLength(2000)
                        ->helperText('Optional longer text for this category. Yours to edit and never overwritten. The site shows the blurb today; this text is kept for the category page.')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('jobs'))
            ->defaultSort('position')
            ->paginated([25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('position')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable()->weight('medium'),
                Tables\Columns\TextColumn::make('blurb')->limit(70)->color('gray')->toggleable(),
                Tables\Columns\TextColumn::make('jobs_count')->label('Jobs')->sortable()->alignEnd(),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Admin::viewOnSite(fn (Category $record): string => url(app(\App\Domains\Web\Support\SiteData::class)->categoryUrl($record))),
                SeoAction::make(fn (Category $record, string $hub): string => "/{$hub}/category/{$record->slug}", perHub: true),
                Tables\Actions\Action::make('jobs')
                    ->label('Jobs')
                    ->icon('heroicon-o-briefcase')
                    ->color('gray')
                    ->url(fn (Category $record): string => JobResource::getUrl('index', ['tableFilters' => ['category' => ['value' => $record->id]]])),
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
