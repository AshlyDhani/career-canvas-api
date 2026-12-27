<?php

namespace App\Filament\Resources;

use App\Domains\Admin\Services\FeaturedPlacementManager;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Job;
use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Filament\Resources\FeaturedPlacementResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Featured and sponsored slots. Most come from a paid boost; an admin can also
 * grant a complimentary one and cancel any that is running. A placement is a
 * record of what was sold, so it is not edited or deleted afterwards.
 */
class FeaturedPlacementResource extends Resource
{
    protected static ?string $model = FeaturedPlacement::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-star';

    protected static ?string $navigationLabel = 'Featured placements';

    protected static ?int $navigationSort = 3;

    public static function canEdit(Model $record): bool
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

    /** The "grant a complimentary placement" form. */
    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Grant a complimentary placement')
                ->description('Starts now and runs for the number of days you set. Featuring an employer post also puts the Featured badge on its public listing.')
                ->columns(2)
                ->schema([
                    Forms\Components\Select::make('placement_type')
                        ->label('Kind')
                        ->options(Admin::enum(PlacementType::class))
                        ->default(PlacementType::Featured->value)
                        ->required()
                        ->selectablePlaceholder(false),
                    Forms\Components\Select::make('placeable_type')
                        ->label('What to feature')
                        ->options(['job_post' => 'Employer job post', 'job_listing' => 'Collected job listing'])
                        ->default('job_post')
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Forms\Set $set) => $set('placeable_id', null))
                        ->selectablePlaceholder(false),
                    Forms\Components\Select::make('placeable_id')
                        ->label('Job')
                        ->required()
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search, Forms\Get $get): array => self::jobOptions($get('placeable_type'), $search))
                        ->getOptionLabelUsing(fn ($value, Forms\Get $get): ?string => self::jobTitle($get('placeable_type'), (int) $value))
                        ->helperText('Type part of the job title.')
                        ->columnSpanFull(),
                    Forms\Components\Select::make('hub')->options(Admin::hubs())->placeholder('All hubs'),
                    Forms\Components\TextInput::make('priority')->numeric()->minValue(0)->maxValue(255)->default(0)->helperText('Higher numbers are shown first.'),
                    Forms\Components\TextInput::make('days')
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(365)
                        ->required()
                        ->default(fn () => (int) config('monetization.durations.featured_days', 30)),
                ]),
        ]);
    }

    /** @return array<int, string> */
    public static function jobOptions(?string $type, string $search): array
    {
        $query = $type === 'job_listing' ? Job::query() : JobPost::query();

        return $query
            ->whereRaw('LOWER(title) LIKE ?', ['%'.mb_strtolower($search).'%'])
            ->latest('id')
            ->limit(25)
            ->pluck('title', 'id')
            ->all();
    }

    public static function jobTitle(?string $type, int $id): ?string
    {
        return $type === 'job_listing'
            ? Job::whereKey($id)->value('title')
            : JobPost::withTrashed()->whereKey($id)->value('title');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('placeable_id')
                    ->label('Job')
                    ->formatStateUsing(fn ($state, FeaturedPlacement $record): string => self::jobTitle($record->placeable_type, (int) $state) ?? 'Deleted job #'.$state)
                    ->description(fn (FeaturedPlacement $record): string => $record->placeable_type === 'job_listing' ? 'Collected listing' : 'Employer post')
                    ->limit(55)
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('placement_type')->label('Kind')->formatStateUsing(fn ($state) => Admin::label($state))->badge()->color('gray'),
                Admin::hubColumn(),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('starts_at')->label('Starts')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('ends_at')->label('Ends')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('user.email')->label('Bought by')->placeholder('Complimentary')->toggleable(),
                Tables\Columns\TextColumn::make('priority')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('payment_id')->label('Payment #')->placeholder('None')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->dateTime('j M Y H:i')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(PlacementStatus::class)),
                Tables\Filters\SelectFilter::make('placement_type')->label('Kind')->options(Admin::enum(PlacementType::class)),
                Tables\Filters\SelectFilter::make('hub')->options(Admin::hubs()),
            ])
            ->actions([
                Tables\Actions\Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Cancel this placement')
                    ->modalDescription('The job stops being featured now (unless another placement still covers it).')
                    ->visible(fn (FeaturedPlacement $record): bool => in_array($record->status, [PlacementStatus::Active, PlacementStatus::Pending], true))
                    ->action(function (FeaturedPlacement $record): void {
                        app(FeaturedPlacementManager::class)->cancel(auth()->user(), $record);
                        Notification::make()->title('Placement cancelled')->success()->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFeaturedPlacements::route('/'),
            'create' => Pages\CreateFeaturedPlacement::route('/create'),
        ];
    }
}
