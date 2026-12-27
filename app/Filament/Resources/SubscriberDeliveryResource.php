<?php

namespace App\Filament\Resources;

use App\Domains\Shared\Models\SubscriberDelivery;
use App\Filament\Resources\SubscriberDeliveryResource\Pages;
use App\Filament\Support\Admin;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The send log of the job alerts: every newsletter and confirmation that went
 * out, or was refused, with the reason. Read only; old lines are dropped by
 * the newsletter command.
 */
class SubscriberDeliveryResource extends Resource
{
    protected static ?string $model = SubscriberDelivery::class;

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationLabel = 'Send log';

    protected static ?string $modelLabel = 'sent alert';

    protected static ?string $pluralModelLabel = 'Send log';

    protected static ?string $slug = 'send-log';

    protected static ?int $navigationSort = 4;

    private const KINDS = ['digest' => 'Newsletter', 'welcome' => 'Confirmation'];

    public static function canCreate(): bool
    {
        return false;
    }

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

    public static function table(Table $table): Table
    {
        return self::columns($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->with('subscriber'))
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['sent' => 'Sent', 'failed' => 'Failed']),
                Tables\Filters\SelectFilter::make('kind')->label('Message')->options(self::KINDS),
                Tables\Filters\SelectFilter::make('channel')->options(['email' => 'Email', 'whatsapp' => 'WhatsApp']),
                Admin::dateFilter('created_at', 'Sent'),
            ])
            ->emptyStateHeading('Nothing sent yet')
            ->emptyStateDescription('Every newsletter and confirmation is listed here as it goes out.');
    }

    /** The log's columns, shared with the list under a subscriber's own form. */
    public static function columns(Table $table, bool $withSubscriber = true): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns(array_values(array_filter([
                Tables\Columns\TextColumn::make('created_at')->label('When')->dateTime('j M Y H:i')->sortable(),
                $withSubscriber
                    ? Tables\Columns\TextColumn::make('subscriber.contact')->label('To')->searchable()->weight('medium')
                        ->url(fn (SubscriberDelivery $record): ?string => $record->subscriber ? SubscriberResource::getUrl('edit', ['record' => $record->subscriber_id]) : null)
                    : null,
                Tables\Columns\TextColumn::make('channel')
                    ->formatStateUsing(fn ($state) => $state === 'whatsapp' ? 'WhatsApp' : 'Email')
                    ->badge()
                    ->color(fn ($state): string => $state === 'whatsapp' ? 'success' : 'info'),
                Tables\Columns\TextColumn::make('kind')->label('Message')->formatStateUsing(fn ($state) => self::KINDS[$state] ?? Admin::label($state)),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn ($state) => Admin::label($state))
                    ->color(fn ($state): string => $state === SubscriberDelivery::SENT ? 'success' : 'danger')
                    ->sortable(),
                Tables\Columns\TextColumn::make('jobs_count')
                    ->label('Jobs')
                    ->formatStateUsing(fn ($state, SubscriberDelivery $record): string => $record->kind !== SubscriberDelivery::DIGEST
                        ? ''
                        : ($record->matched_count > $state ? $state.' of '.$record->matched_count : (string) $state))
                    ->tooltip('Jobs listed in the message, of all that matched'),
                Tables\Columns\TextColumn::make('subject')->limit(60)->placeholder('WhatsApp template')->toggleable()->wrap(),
                Tables\Columns\TextColumn::make('error')->label('Problem')->color('danger')->wrap()->limit(140)->placeholder('None')->toggleable(),
            ])));
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriberDeliveries::route('/'),
        ];
    }
}
