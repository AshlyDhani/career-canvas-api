<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Filament\Candidate\Resources\TrackerResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * A job seeker's own tracker for jobs they applied to anywhere: by email, on
 * another site, in person. Theirs alone; no employer sees it.
 */
class TrackerResource extends Resource
{
    protected static ?string $model = ApplicationTracker::class;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Job tracker';

    protected static ?string $modelLabel = 'tracked job';

    protected static ?string $slug = 'tracker';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id() ?? 0);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('job_title')->required()->maxLength(255)->columnSpanFull(),
            Forms\Components\TextInput::make('company_name')->label('Employer')->maxLength(255),
            Forms\Components\TextInput::make('location')->maxLength(255),
            Forms\Components\Select::make('status')
                ->label('Stage')
                ->options(Admin::enum(ApplicationStatus::class))
                ->default(ApplicationStatus::Applied->value)
                ->required()
                ->selectablePlaceholder(false),
            Forms\Components\DatePicker::make('applied_at')->label('Applied on')->maxDate(now()),
            Forms\Components\TextInput::make('job_url')->label('Link to the advert')->url()->maxLength(255)->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->rows(3)->maxLength(5000)->columnSpanFull()
                ->placeholder('Who you spoke to, what to follow up, salary discussed.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('Nothing tracked yet')
            ->emptyStateDescription('Keep every job you apply for in one place, wherever you applied.')
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
            ->columns([
                Tables\Columns\TextColumn::make('job_title')
                    ->label('Job')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (ApplicationTracker $record): ?string => $record->company_name),
                Tables\Columns\SelectColumn::make('status')
                    ->label('Stage')
                    ->options(Admin::enum(ApplicationStatus::class))
                    ->selectablePlaceholder(false),
                Tables\Columns\TextColumn::make('applied_at')->label('Applied')->date('j M Y')->sortable()->placeholder('Not yet'),
                Tables\Columns\TextColumn::make('notes')->limit(50)->toggleable(),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Stage')->options(Admin::enum(ApplicationStatus::class)),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label('Open advert')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Open advert')
                    ->url(fn (ApplicationTracker $record): ?string => $record->job_url, shouldOpenInNewTab: true)
                    ->visible(fn (ApplicationTracker $record): bool => filled($record->job_url) && preg_match('#^https?://#i', $record->job_url) === 1),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageTracker::route('/'),
        ];
    }
}
