<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\Candidate\Enums\AlertFrequency;
use App\Domains\Candidate\Models\JobAlert;
use App\Filament\Candidate\Resources\JobAlertResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Email alerts a job seeker set up: new jobs that match are sent to them. */
class JobAlertResource extends Resource
{
    protected static ?string $model = JobAlert::class;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationLabel = 'Job alerts';

    protected static ?string $modelLabel = 'job alert';

    protected static ?string $slug = 'job-alerts';

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id() ?? 0);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\Select::make('hub')
                ->label('Jobs from')
                ->options(Admin::hubs())
                ->default('zimbabwe')
                ->required()
                ->selectablePlaceholder(false),
            Forms\Components\Select::make('frequency')
                ->label('How often')
                ->options(Admin::enum(AlertFrequency::class))
                ->default(AlertFrequency::Daily->value)
                ->required()
                ->selectablePlaceholder(false),
            Forms\Components\TextInput::make('keywords')
                ->maxLength(255)
                ->placeholder('accountant, driver Harare')
                ->helperText('Leave blank for every new job.'),
            Forms\Components\Select::make('filters.category')
                ->label('Category')
                ->options(Admin::categoryNames())
                ->searchable()
                ->placeholder('Any category'),
            Forms\Components\Toggle::make('is_active')->label('Switched on')->default(true)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No job alerts')
            ->emptyStateDescription('Set one up and matching jobs are emailed to you as they are posted.')
            ->emptyStateIcon('heroicon-o-bell-alert')
            ->columns([
                Tables\Columns\TextColumn::make('keywords')
                    ->label('Looking for')
                    ->placeholder('Every new job')
                    ->weight('medium')
                    ->description(fn (JobAlert $record): ?string => is_string($record->filters['category'] ?? null) ? $record->filters['category'] : null),
                Admin::hubColumn(),
                Tables\Columns\TextColumn::make('frequency')->label('How often')->formatStateUsing(fn ($state) => Admin::label($state)),
                Tables\Columns\ToggleColumn::make('is_active')->label('On'),
                Tables\Columns\TextColumn::make('last_sent_at')->label('Last sent')->since()->placeholder('Not yet'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    // Filters this form does not show are kept as they were.
                    ->mutateFormDataUsing(function (array $data, JobAlert $record): array {
                        $data['filters'] = array_filter(array_merge((array) $record->filters, (array) ($data['filters'] ?? []))) ?: null;

                        return $data;
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageJobAlerts::route('/'),
        ];
    }
}
