<?php

namespace App\Filament\Candidate\Resources;

use App\Domains\Candidate\Enums\DocumentType;
use App\Domains\Candidate\Models\Document;
use App\Filament\Candidate\Resources\DocumentResource\Pages;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;

/**
 * A job seeker's own files: an uploaded CV, certificates, cover letters. Kept
 * on the private disk and only ever sent back to their owner here. An uploaded
 * CV is also what an employer downloads for someone who applied without
 * building a CV on the site.
 */
class DocumentResource extends Resource
{
    public const DISK = 'local';

    public const TYPES = [
        'cv_upload' => 'CV',
        'cover_letter' => 'Cover letter',
        'certificate' => 'Certificate',
        'other' => 'Other',
    ];

    protected static ?string $model = Document::class;

    protected static ?string $navigationGroup = 'My details';

    protected static ?string $navigationIcon = 'heroicon-o-folder';

    protected static ?string $navigationLabel = 'Documents';

    protected static ?string $modelLabel = 'document';

    protected static ?string $slug = 'documents';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('user_id', auth()->id() ?? 0);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No documents')
            ->emptyStateDescription('Upload your CV and certificates so they are ready when you apply.')
            ->emptyStateIcon('heroicon-o-folder')
            ->columns([
                Tables\Columns\TextColumn::make('original_name')->label('File')->searchable()->weight('medium')->wrap(),
                Tables\Columns\TextColumn::make('type')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (DocumentType $state): string => self::TYPES[$state->value] ?? $state->value),
                Tables\Columns\TextColumn::make('size')->formatStateUsing(fn (?int $state): string => Number::fileSize((int) $state)),
                Tables\Columns\TextColumn::make('created_at')->label('Uploaded')->date('j M Y')->sortable(),
            ])
            ->actions([
                Tables\Actions\Action::make('download')
                    ->label('Download')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Download')
                    ->action(function (Document $record) {
                        $disk = Storage::disk($record->disk);

                        if (! $disk->exists($record->path)) {
                            Notification::make()->title('This file is no longer stored. Please upload it again.')->warning()->send();

                            return null;
                        }

                        return $disk->download($record->path, $record->original_name);
                    }),
                Tables\Actions\DeleteAction::make()
                    ->after(fn (Document $record) => Storage::disk($record->disk)->delete($record->path)),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageDocuments::route('/'),
        ];
    }
}
