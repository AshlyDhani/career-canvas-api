<?php

namespace App\Filament\Resources;

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Models\ArticleCategory;
use App\Filament\Resources\ArticleResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Blog articles and career guides (/blog). */
class ArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static ?string $navigationGroup = 'Content';

    protected static ?string $navigationIcon = 'heroicon-o-newspaper';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'excerpt'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['Status' => Admin::label($record->status)];
    }

    public static function form(Form $form): Form
    {
        return $form->columns(3)->schema([
            Forms\Components\Group::make()
                ->columnSpan(2)
                ->schema([
                    Forms\Components\Section::make('Article')
                        ->schema([
                            Forms\Components\TextInput::make('title')->required()->maxLength(255),
                            Admin::slug('title', Article::class),
                            Forms\Components\Textarea::make('excerpt')
                                ->rows(2)
                                ->maxLength(500)
                                ->helperText('One or two sentences shown on the blog list and used as the search description when none is set below.'),
                            Forms\Components\RichEditor::make('body')
                                ->required()
                                ->toolbarButtons(['bold', 'italic', 'underline', 'strike', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'link', 'codeBlock', 'undo', 'redo'])
                                ->helperText('Use Heading (h2) for sections and Subheading (h3) inside them. To add a picture, use the cover image link.'),
                        ]),

                    Forms\Components\Section::make('Search and sharing')
                        ->description('Optional. Left blank, the title, excerpt and cover image are used.')
                        ->collapsed(fn (?Article $record): bool => $record === null || (blank($record->meta_title) && blank($record->meta_description) && blank($record->og_image_url) && ! $record->noindex))
                        ->schema([
                            Forms\Components\TextInput::make('meta_title')->label('Search title')->maxLength(255)->helperText('Best under 60 characters.'),
                            Forms\Components\Textarea::make('meta_description')->label('Search description')->rows(2)->maxLength(255)->helperText('Best under 160 characters.'),
                            Forms\Components\TextInput::make('og_image_url')->label('Sharing image link')->url()->maxLength(255),
                            Forms\Components\Toggle::make('noindex')->label('Hide from search engines'),
                        ]),
                ]),

            Forms\Components\Group::make()
                ->columnSpan(1)
                ->schema([
                    Forms\Components\Section::make('Publishing')
                        ->schema([
                            Forms\Components\Select::make('status')
                                ->options(['draft' => 'Draft', 'published' => 'Published'])
                                ->default('draft')
                                ->required()
                                ->selectablePlaceholder(false),
                            Forms\Components\DateTimePicker::make('published_at')
                                ->label('Publish date')
                                ->seconds(false)
                                ->default(fn () => now())
                                ->helperText('A future date schedules the article.'),
                        ]),

                    Forms\Components\Section::make('Filing')
                        ->schema([
                            Forms\Components\Select::make('article_category_id')
                                ->label('Category')
                                ->relationship('category', 'name')
                                ->searchable()
                                ->preload()
                                ->createOptionForm([
                                    Forms\Components\TextInput::make('name')->required()->maxLength(255),
                                ])
                                ->createOptionUsing(fn (array $data): int => ArticleCategory::create([
                                    'name' => $data['name'],
                                    'slug' => Admin::uniqueSlug($data['name'], ArticleCategory::class),
                                ])->getKey()),
                            Forms\Components\Select::make('hub')->options(Admin::hubs())->placeholder('All hubs'),
                            Forms\Components\TextInput::make('author_name')->label('Author')->required()->maxLength(255)->default('Editorial Team'),
                            Forms\Components\TextInput::make('cover_image_url')->label('Cover image link')->url()->maxLength(255),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('category'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('title')->searchable()->sortable()->limit(70)->wrap()->weight('medium')->extraAttributes(['style' => 'min-width: 17rem']),
                Tables\Columns\TextColumn::make('category.name')->label('Category')->placeholder('None')->badge()->color('gray'),
                Admin::hubColumn()->toggleable(),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('published_at')->label('Published')->date('j M Y')->sortable()->placeholder('Not set'),
                Tables\Columns\TextColumn::make('author_name')->label('Author')->toggleable(),
                Tables\Columns\IconColumn::make('noindex')->label('Hidden from search')->boolean()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('slug')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']),
                Tables\Filters\SelectFilter::make('category')->relationship('category', 'name')->preload(),
                Tables\Filters\SelectFilter::make('hub')->options(Admin::hubs()),
                Admin::dateFilter('published_at', 'Published'),
            ])
            ->actions([
                Admin::viewOnSite(fn (Article $record): ?string => $record->status === 'published' && ($record->published_at === null || $record->published_at->isPast())
                    ? route('blog.show', $record->slug)
                    : null),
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
            'index' => Pages\ListArticles::route('/'),
            'create' => Pages\CreateArticle::route('/create'),
            'edit' => Pages\EditArticle::route('/{record}/edit'),
        ];
    }
}
