<?php

namespace App\Filament\Advertiser\Resources;

use App\Domains\Advertising\Models\AdCampaign;
use App\Filament\Advertiser\Resources\CampaignResource\Pages;
use App\Filament\Advertiser\Support\CampaignUi;
use App\Filament\Advertiser\Support\Mine;
use App\Filament\Advertiser\Widgets\ClicksChart;
use App\Filament\Advertiser\Widgets\DailyFigures;
use App\Filament\Advertiser\Widgets\ImpressionsChart;
use App\Filament\Advertiser\Widgets\PerformanceStats;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The signed-in advertiser's bookings. A booking is made on /advertise and
 * settled by payment and review, so nothing is typed in or deleted here: the
 * advertiser reads where it stands, pays, replaces artwork that was sent
 * back, and downloads the report.
 */
class CampaignResource extends Resource
{
    protected static ?string $model = AdCampaign::class;

    protected static ?string $slug = 'adverts';

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'My adverts';

    protected static ?string $modelLabel = 'advert';

    protected static ?string $pluralModelLabel = 'adverts';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return Mine::campaigns();
    }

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

    public static function getNavigationBadge(): ?string
    {
        $needsYou = Mine::campaigns()->inState(AdCampaign::CHANGES_NEEDED)->count()
            + Mine::campaigns()->inState(AdCampaign::AWAITING_PAYMENT)->count();

        return $needsYou > 0 ? (string) $needsYou : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Waiting for you: a payment or new artwork';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Booking')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('state')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => AdCampaign::STATES[$state] ?? $state)
                        ->color(fn (string $state): string => AdCampaign::STATE_COLORS[$state] ?? 'gray'),
                    Infolists\Components\TextEntry::make('package_name')->label('Package'),
                    Infolists\Components\TextEntry::make('run')->getStateUsing(fn (AdCampaign $record): string => CampaignUi::run($record))
                        ->helperText(fn (AdCampaign $record): string => $record->days.' days'),
                    Infolists\Components\TextEntry::make('amount')
                        ->label(fn (AdCampaign $record): string => $record->isPaid() ? 'Paid' : 'To pay')
                        ->formatStateUsing(fn (AdCampaign $record): string => $record->money())
                        ->helperText(fn (AdCampaign $record): string => AdCampaign::METHODS[$record->payment_method] ?? ''),
                    Infolists\Components\TextEntry::make('review_note')
                        ->label('What to change')
                        ->color('danger')
                        ->icon('heroicon-o-exclamation-triangle')
                        ->visible(fn (AdCampaign $record): bool => $record->state() === AdCampaign::CHANGES_NEEDED && filled($record->review_note))
                        ->helperText('Use "Replace artwork" above to send a new version. Your booking and payment are kept.')
                        ->columnSpanFull(),
                ]),
            CampaignUi::advertSection(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (AdCampaign $record): string => self::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('No adverts yet')
            ->emptyStateDescription('Book your first advert and it shows here, with its figures from the day it goes live.')
            ->emptyStateIcon('heroicon-o-megaphone')
            ->emptyStateActions([
                Tables\Actions\Action::make('book')->label('Book an advert')->icon('heroicon-o-plus')->url('/advertise#book', shouldOpenInNewTab: true),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('Booking')->formatStateUsing(fn (AdCampaign $record): string => $record->reference())->sortable(),
                Tables\Columns\TextColumn::make('package_name')->label('Package')->weight('medium')
                    ->description(fn (AdCampaign $record): string => $record->company),
                CampaignUi::stateColumn(),
                CampaignUi::runColumn(),
                Tables\Columns\TextColumn::make('views')->label('Impressions')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('clicks')->numeric()->alignEnd()->sortable(),
                CampaignUi::rateColumn(),
                Tables\Columns\TextColumn::make('amount')->label('Price')->formatStateUsing(fn (AdCampaign $record): string => $record->money())->alignEnd()->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('state')
                    ->label('Status')
                    ->options(AdCampaign::STATES)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->inState($data['value']) : $query),
            ])
            ->actions([
                Tables\Actions\Action::make('pay')
                    ->label('Pay')
                    ->icon('heroicon-o-credit-card')
                    ->color('warning')
                    ->url(fn (AdCampaign $record): string => $record->statusPath(), shouldOpenInNewTab: true)
                    ->visible(fn (AdCampaign $record): bool => $record->state() === AdCampaign::AWAITING_PAYMENT),
                Tables\Actions\Action::make('artwork')
                    ->label('Replace artwork')
                    ->icon('heroicon-o-photo')
                    ->color('danger')
                    ->modalHeading('Replace the artwork')
                    ->modalSubmitActionLabel('Send for review')
                    ->form(fn (AdCampaign $record): array => CampaignUi::artworkForm($record))
                    ->action(fn (AdCampaign $record, array $data) => CampaignUi::saveArtwork($record, $data))
                    ->visible(fn (AdCampaign $record): bool => $record->state() === AdCampaign::CHANGES_NEEDED),
                Tables\Actions\Action::make('report')
                    ->label('Report')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->action(fn (AdCampaign $record) => CampaignUi::download($record))
                    ->visible(fn (AdCampaign $record): bool => $record->starts_at !== null),
            ])
            ->bulkActions([]);
    }

    public static function getWidgets(): array
    {
        return [PerformanceStats::class, ImpressionsChart::class, ClicksChart::class, DailyFigures::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCampaigns::route('/'),
            'view' => Pages\ViewCampaign::route('/{record}'),
        ];
    }
}
