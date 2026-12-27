<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\Candidate\Enums\CvVisibility;
use App\Domains\Candidate\Models\Cv;
use App\Domains\Candidate\Services\CvPdfService;
use App\Filament\Candidate\Resources\CvResource\Pages;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The CVs a job seeker built with the site's CV builder: download them, pick
 * the main one (sent with applications) and choose who can find each in the
 * CV database. Writing a CV happens in the builder itself.
 */
class CvResource extends Resource
{
    public const VISIBILITY = [
        'visible' => 'Employers can find me',
        'anonymous' => 'Find me, but hide my name',
        'hidden' => 'Not in the CV database',
    ];

    protected static ?string $model = Cv::class;

    protected static ?string $navigationGroup = 'My details';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'My CVs';

    protected static ?string $modelLabel = 'CV';

    protected static ?string $pluralModelLabel = 'CVs';

    protected static ?string $slug = 'cvs';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id() ?? 0);
    }

    public static function canCreate(): bool
    {
        return false; // written in the CV builder
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('template'))
            ->defaultSort('updated_at', 'desc')
            ->emptyStateHeading('No CV yet')
            ->emptyStateDescription('Build one free in a few minutes with the CV builder, then download it as a PDF.')
            ->emptyStateIcon('heroicon-o-document-text')
            ->emptyStateActions([
                Tables\Actions\Action::make('build')
                    ->label('Open the CV builder')
                    ->url('/cv/builder', shouldOpenInNewTab: true),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->weight('medium')
                    ->description(fn (Cv $record): ?string => $record->template?->name),
                Tables\Columns\IconColumn::make('is_primary')->label('Main CV')->boolean(),
                Tables\Columns\SelectColumn::make('visibility')
                    ->label('CV database')
                    ->options(self::VISIBILITY)
                    ->selectablePlaceholder(false),
                Tables\Columns\TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->actions([
                Tables\Actions\Action::make('download')
                    ->label('PDF')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->action(function (Cv $record) {
                        $service = app(CvPdfService::class);
                        $pdf = $service->render($record);

                        return response()->streamDownload(function () use ($pdf): void {
                            echo $pdf->output();
                        }, $service->filename($record), ['Content-Type' => 'application/pdf']);
                    }),
                Tables\Actions\Action::make('primary')
                    ->label('Make main')
                    ->icon('heroicon-o-star')
                    ->color('gray')
                    ->visible(fn (Cv $record): bool => ! $record->is_primary)
                    ->action(function (Cv $record): void {
                        Cv::where('user_id', $record->user_id)->whereKeyNot($record->id)->update(['is_primary' => false]);
                        $record->update(['is_primary' => true]);
                        Notification::make()->title('"'.$record->title.'" is now your main CV')->success()->send();
                    }),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageCvs::route('/'),
        ];
    }
}
