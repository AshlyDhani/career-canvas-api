<?php

namespace App\Filament\Resources;

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Filament\Resources\AutoApplicationLogResource\Pages;
use App\Filament\Support\Admin;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every advert auto apply has read, for whom, and what became of it. Read
 * only, and without the letters themselves: those are the job seeker's own.
 */
class AutoApplicationLogResource extends Resource
{
    protected static ?string $model = AutoApplication::class;

    protected static ?string $navigationGroup = 'Candidates';

    protected static ?string $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $navigationLabel = 'Auto apply log';

    protected static ?string $modelLabel = 'auto application';

    protected static ?string $slug = 'auto-apply-log';

    protected static ?int $navigationSort = 6;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Nothing has been written yet')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i')->sortable(),
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Job seeker')
                    ->searchable()
                    ->description(fn (AutoApplication $record): ?string => $record->user?->email),
                Tables\Columns\TextColumn::make('job_title')
                    ->label('Job')
                    ->searchable()
                    ->wrap()
                    ->description(fn (AutoApplication $record): ?string => $record->company_name)
                    ->url(fn (AutoApplication $record): ?string => $record->job_url, shouldOpenInNewTab: true),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (ApplicationState $state): string => $state === ApplicationState::Review ? 'Waiting for approval' : $state->label())
                    ->color(fn (ApplicationState $state): string => $state->color()),
                Tables\Columns\TextColumn::make('to_email')->label('To')->placeholder('None')->toggleable(),
                Tables\Columns\TextColumn::make('error')->label('Note')->limit(60)->tooltip(fn (AutoApplication $record): ?string => $record->error)->placeholder('')->toggleable(),
                Tables\Columns\TextColumn::make('input_tokens')
                    ->label('Tokens in / out')
                    ->state(fn (AutoApplication $record): string => number_format((int) $record->input_tokens).' / '.number_format((int) $record->output_tokens))
                    ->toggleable(),
                Tables\Columns\TextColumn::make('sent_at')->label('Sent')->dateTime('j M Y, H:i')->placeholder('Not sent')->sortable()->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(collect(ApplicationState::cases())->mapWithKeys(fn (ApplicationState $state) => [$state->value => $state->label()])->all()),
                Admin::dateFilter('created_at', 'Written'),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAutoApplicationLog::route('/'),
        ];
    }
}
