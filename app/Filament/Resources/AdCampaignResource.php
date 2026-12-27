<?php

namespace App\Filament\Resources;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Services\CampaignReview;
use App\Domains\Advertising\Services\CampaignSettlement;
use App\Domains\Advertising\Services\CampaignStats;
use App\Domains\Admin\Services\AdminAudit;
use App\Filament\Advertiser\Support\CampaignUi;
use App\Filament\Resources\AdCampaignResource\Pages;
use App\Filament\Support\Admin;
use Filament\Forms;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Adverts that businesses booked on /advertise. A booking is made by the
 * client and paid through Paynow, so it is not typed in here. What the office
 * does: look at the artwork and approve it or send it back, mark a bank
 * transfer as paid, and call a booking off.
 *
 * A booking that is paid and approved goes on the site by itself, as a booked
 * partner promotion (Settings, Partner promotions) with the run's dates.
 *
 * The address says "advert-bookings": ad blockers hide pages whose address
 * contains "/ads".
 */
class AdCampaignResource extends Resource
{
    protected static ?string $model = AdCampaign::class;

    protected static ?string $slug = 'advert-bookings';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-megaphone';

    protected static ?string $navigationLabel = 'Advert bookings';

    protected static ?string $modelLabel = 'advert booking';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = AdCampaign::query()->inState(AdCampaign::IN_REVIEW)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Paid and waiting for you to check the artwork';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Booking')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('id')->label('Booking')->formatStateUsing(fn (AdCampaign $record): string => $record->reference()),
                    Infolists\Components\TextEntry::make('state')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => AdCampaign::STATES[$state] ?? $state)
                        ->color(fn (string $state): string => AdCampaign::STATE_COLORS[$state] ?? 'gray'),
                    Infolists\Components\TextEntry::make('package_name')->label('Package'),
                    Infolists\Components\TextEntry::make('run')->getStateUsing(fn (AdCampaign $record): string => CampaignUi::run($record).' ('.$record->days.' days)'),
                    Infolists\Components\TextEntry::make('amount')->formatStateUsing(fn (AdCampaign $record): string => $record->money()),
                    Infolists\Components\TextEntry::make('payment_method')->label('Pays with')->formatStateUsing(fn (string $state): string => AdCampaign::METHODS[$state] ?? Admin::label($state)),
                    Infolists\Components\TextEntry::make('payment_status')->label('Payment')->badge()
                        ->formatStateUsing(fn ($state) => Admin::label($state))
                        ->color(fn ($state) => Admin::statusColor($state)),
                    Infolists\Components\TextEntry::make('paynow_reference')->label('Payment reference')->placeholder('None')->copyable(),
                    Infolists\Components\TextEntry::make('review_note')->label('Sent back with')->color('danger')
                        ->visible(fn (AdCampaign $record): bool => filled($record->review_note))->columnSpanFull(),
                ]),
            CampaignUi::advertSection(),
            Infolists\Components\Section::make('Client')
                ->columns(4)
                ->schema([
                    Infolists\Components\TextEntry::make('company'),
                    Infolists\Components\TextEntry::make('contact_name')->label('Contact'),
                    Infolists\Components\TextEntry::make('email')->copyable(),
                    Infolists\Components\TextEntry::make('phone')->placeholder('Not given')->copyable(),
                    Infolists\Components\TextEntry::make('notes')->label('Their note')->placeholder('None')->columnSpanFull(),
                ]),
            Infolists\Components\Section::make('Results so far')
                ->columns(4)
                ->visible(fn (AdCampaign $record): bool => $record->starts_at !== null)
                ->schema([
                    Infolists\Components\TextEntry::make('views')->label('Impressions')->numeric(),
                    Infolists\Components\TextEntry::make('clicks')->numeric(),
                    Infolists\Components\TextEntry::make('click_rate')->label('Click rate')
                        ->getStateUsing(fn (AdCampaign $record): string => ($rate = $record->ctr()) === null ? 'n/a' : number_format($rate, 2).'%'),
                    Infolists\Components\TextEntry::make('days_left')->label('Days left')
                        ->getStateUsing(fn (AdCampaign $record): string => (string) ($record->daysLeft() ?? 'n/a')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('Booking')->formatStateUsing(fn (AdCampaign $record): string => $record->reference())->sortable(),
                Tables\Columns\TextColumn::make('company')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (AdCampaign $record): string => $record->contact_name.', '.$record->email),
                Tables\Columns\TextColumn::make('package_name')->label('Package')->badge()->color('gray'),
                CampaignUi::stateColumn(),
                Tables\Columns\TextColumn::make('amount')->formatStateUsing(fn (AdCampaign $record): string => $record->money())->alignEnd()->sortable()
                    ->description(fn (AdCampaign $record): string => $record->isPaid() ? 'Paid' : (AdCampaign::METHODS[$record->payment_method] ?? '')),
                CampaignUi::runColumn(),
                Tables\Columns\TextColumn::make('views')->label('Impressions')->numeric()->alignEnd()->sortable(),
                Tables\Columns\TextColumn::make('clicks')->numeric()->alignEnd()->sortable(),
                CampaignUi::rateColumn()->toggleable(),
                Tables\Columns\TextColumn::make('created_at')->label('Booked')->since()->sortable()
                    ->tooltip(fn (AdCampaign $record): ?string => $record->created_at?->format('j M Y H:i')),
                Tables\Columns\TextColumn::make('email')->searchable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('paynow_reference')->label('Payment ref')->searchable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('state')
                    ->label('Status')
                    ->options(AdCampaign::STATES)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->inState($data['value']) : $query),
                Tables\Filters\SelectFilter::make('package_code')
                    ->label('Package')
                    ->options(fn (): array => AdCampaign::query()->distinct()->orderBy('package_name')->pluck('package_name', 'package_code')->all()),
                Admin::dateFilter('created_at', 'Booked'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalHeading(fn (AdCampaign $record): string => $record->company.': '.$record->package_name),
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->tooltip('Approve the artwork')
                    ->requiresConfirmation()
                    ->modalHeading('Approve this advert')
                    ->modalDescription(fn (AdCampaign $record): string => $record->isPaid()
                        ? 'It goes on the site straight away (or on the start date the client asked for) and the client is emailed. The run of '.$record->days.' days starts then.'
                        : 'It is not paid yet. It goes on the site as soon as the payment is in, and the client is emailed that the artwork is fine.')
                    ->visible(fn (AdCampaign $record): bool => ! $record->isApproved() && ! $record->isCancelled())
                    ->action(function (AdCampaign $record): void {
                        $campaign = app(CampaignReview::class)->approve($record, auth()->user());
                        Notification::make()->title('Approved: '.$campaign->stateLabel())->success()->send();
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('reject')
                        ->label('Send back for changes')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('danger')
                        ->modalHeading('Send the artwork back')
                        ->modalDescription('The client is emailed what you write here and can upload new artwork from their dashboard. Their booking and payment are kept. If the advert is on the site it comes off until you approve the new version.')
                        ->form([
                            Forms\Components\Textarea::make('note')->label('What needs to change')->required()->rows(4)->maxLength(1000),
                        ])
                        ->visible(fn (AdCampaign $record): bool => ! $record->isCancelled() && $record->review_status !== AdCampaign::REVIEW_REJECTED)
                        ->action(function (AdCampaign $record, array $data): void {
                            app(CampaignReview::class)->reject($record, auth()->user(), (string) $data['note']);
                            Notification::make()->title('Sent back to the client')->success()->send();
                        }),
                    Tables\Actions\Action::make('mark_paid')
                        ->label('Mark as paid')
                        ->icon('heroicon-o-banknotes')
                        ->color('success')
                        ->modalHeading('Mark this booking as paid')
                        ->modalDescription('Use this only when you have seen the money (a bank transfer, cash). The client is emailed a payment confirmation, and an approved advert goes on the site.')
                        ->form([
                            Forms\Components\TextInput::make('reference')->label('Payment reference (optional)')->maxLength(255),
                        ])
                        ->visible(fn (AdCampaign $record): bool => ! $record->isPaid() && ! $record->isCancelled())
                        ->action(function (AdCampaign $record, array $data): void {
                            app(CampaignSettlement::class)->markPaid($record, $data['reference'] ?? null);
                            app(AdminAudit::class)->record(auth()->user(), 'advert.marked_paid', $record, metadata: ['reference' => $data['reference'] ?? null]);
                            Notification::make()->title('Booking marked as paid')->success()->send();
                        }),
                    Tables\Actions\Action::make('recheck')
                        ->label('Check with Paynow')
                        ->icon('heroicon-o-arrow-path')
                        ->visible(fn (AdCampaign $record): bool => $record->payment_status === AdCampaign::PAY_PENDING && filled($record->paynow_poll_url))
                        ->action(function (AdCampaign $record): void {
                            $campaign = app(CampaignSettlement::class)->refresh($record);
                            Notification::make()->title('Paynow says: '.Admin::label($campaign->payment_status))->info()->send();
                        }),
                    Tables\Actions\Action::make('report')
                        ->label('Download report')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->visible(fn (AdCampaign $record): bool => $record->starts_at !== null)
                        ->action(fn (AdCampaign $record) => CampaignUi::download($record)),
                    Tables\Actions\Action::make('promotion')
                        ->label('Open its promotion')
                        ->icon('heroicon-o-gift')
                        ->visible(fn (AdCampaign $record): bool => $record->promotion_id !== null && $record->promotion()->exists())
                        ->url(fn (AdCampaign $record): string => PromotionResource::getUrl('edit', ['record' => $record->promotion_id])),
                    Tables\Actions\Action::make('cancel')
                        ->label('Cancel booking')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Cancel this booking')
                        ->modalDescription('The advert comes off the site and the booking is closed. Nobody is emailed and no money moves: arrange any refund with the client yourself.')
                        ->visible(fn (AdCampaign $record): bool => ! $record->isCancelled())
                        ->action(function (AdCampaign $record): void {
                            app(CampaignReview::class)->cancel($record, auth()->user());
                            Notification::make()->title('Booking cancelled')->success()->send();
                        }),
                    Tables\Actions\DeleteAction::make()
                        ->visible(fn (AdCampaign $record): bool => ! $record->isPaid())
                        ->modalDescription('Removes this unpaid booking. Paid bookings are kept as a sales record.'),
                ]),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdCampaigns::route('/'),
        ];
    }

    /** Figures in the list are read from the adverts when the page opens. */
    public static function syncRunning(): void
    {
        app(CampaignStats::class)->syncMany(
            AdCampaign::query()->whereNotNull('promotion_id')->where('ends_at', '>', now()->subDay())->get(),
        );
    }
}
