<?php

namespace App\Filament\Resources;

use App\Domains\Aggregation\Enums\RunStatus;
use App\Domains\Aggregation\Models\SourceRun;
use App\Filament\Resources\SourceRunResource\Pages;
use App\Filament\Support\Admin;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Log of collection runs, written by the collector. View and prune only. */
class SourceRunResource extends Resource
{
    protected static ?string $model = SourceRun::class;

    protected static ?string $navigationGroup = 'Job sources';

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Collection runs';

    protected static ?string $modelLabel = 'collection run';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Run')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('source.name')->label('Source')->columnSpan(2),
                    Infolists\Components\TextEntry::make('status')->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('started_at')->dateTime('j M Y H:i:s')->placeholder('Not started'),
                    Infolists\Components\TextEntry::make('listings_found')->label('Found'),
                    Infolists\Components\TextEntry::make('listings_created')->label('New'),
                    Infolists\Components\TextEntry::make('listings_updated')->label('Updated'),
                    Infolists\Components\TextEntry::make('listings_duplicated')->label('Duplicates'),
                    Infolists\Components\TextEntry::make('finished_at')->dateTime('j M Y H:i:s')->placeholder('Not finished'),
                ]),
            Infolists\Components\Section::make('Error')
                ->visible(fn (SourceRun $record): bool => filled($record->error))
                ->schema([
                    Infolists\Components\TextEntry::make('error')->hiddenLabel()->fontFamily('mono'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('source'))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('source.name')->label('Source')->searchable()->weight('medium'),
                Admin::statusColumn(),
                Tables\Columns\TextColumn::make('started_at')->label('Started')->since()->sortable()
                    ->tooltip(fn (SourceRun $record): ?string => $record->started_at?->format('j M Y H:i:s')),
                Tables\Columns\TextColumn::make('listings_found')->label('Found')->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('listings_created')->label('New')->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('listings_updated')->label('Updated')->alignEnd()->toggleable(),
                Tables\Columns\TextColumn::make('error')->limit(60)->color('danger')->placeholder('')->toggleable(),
                Tables\Columns\TextColumn::make('listings_duplicated')->label('Duplicates')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('finished_at')->label('Finished')->dateTime('j M Y H:i:s')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(Admin::enum(RunStatus::class)),
                Tables\Filters\SelectFilter::make('source')->relationship('source', 'name')->searchable()->preload(),
                Admin::dateFilter('started_at', 'Started'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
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
            'index' => Pages\ListSourceRuns::route('/'),
        ];
    }
}
