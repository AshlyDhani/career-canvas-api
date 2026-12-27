<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\SavedJob;
use App\Domains\Jobs\Models\Job;
use App\Filament\Candidate\Resources\SavedJobResource\Pages;
use App\Filament\Support\Admin;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Jobs a job seeker bookmarked on the site. */
class SavedJobResource extends Resource
{
    protected static ?string $model = SavedJob::class;

    protected static ?string $navigationGroup = 'Job search';

    protected static ?string $navigationIcon = 'heroicon-o-bookmark';

    protected static ?string $navigationLabel = 'Saved jobs';

    protected static ?string $modelLabel = 'saved job';

    protected static ?string $slug = 'saved-jobs';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id() ?? 0);
    }

    public static function canCreate(): bool
    {
        return false; // saved from a job's page
    }

    /** The job's public page, while it is still on the site. */
    public static function jobUrl(SavedJob $saved): ?string
    {
        $slug = $saved->job_source === JobSource::Post
            ? Job::where('job_post_id', $saved->job_id)->value('slug')
            : Job::whereKey($saved->job_id)->value('slug');

        return $slug ? route('jobs.show', $slug) : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No saved jobs')
            ->emptyStateDescription('Save a job from its page to come back to it later.')
            ->emptyStateIcon('heroicon-o-bookmark')
            ->columns([
                Tables\Columns\TextColumn::make('job_title')
                    ->label('Job')
                    ->searchable()
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (SavedJob $record): ?string => $record->company_name),
                Tables\Columns\TextColumn::make('location')->placeholder('Not given'),
                Admin::hubColumn(),
                Tables\Columns\TextColumn::make('created_at')->label('Saved')->since()->sortable(),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->label('View job')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (SavedJob $record): ?string => self::jobUrl($record), shouldOpenInNewTab: true)
                    ->visible(fn (SavedJob $record): bool => self::jobUrl($record) !== null),
                Tables\Actions\DeleteAction::make()->label('Remove')->tooltip('Remove')->modalHeading('Remove this saved job'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([Tables\Actions\DeleteBulkAction::make()->label('Remove')]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSavedJobs::route('/'),
        ];
    }
}
