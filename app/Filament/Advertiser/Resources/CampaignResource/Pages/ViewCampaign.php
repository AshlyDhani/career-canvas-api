<?php

namespace App\Filament\Advertiser\Resources\CampaignResource\Pages;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Services\CampaignStats;
use App\Filament\Advertiser\Resources\CampaignResource;
use App\Filament\Advertiser\Support\CampaignUi;
use App\Filament\Advertiser\Widgets\ClicksChart;
use App\Filament\Advertiser\Widgets\DailyFigures;
use App\Filament\Advertiser\Widgets\ImpressionsChart;
use App\Filament\Advertiser\Widgets\PerformanceStats;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

/** One advert: where it stands, what it shows, and how it did each day. */
class ViewCampaign extends ViewRecord
{
    protected static string $resource = CampaignResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Read the advert's counters now, so the page is right to the minute.
        $this->record = app(CampaignStats::class)->sync($this->getRecord());
    }

    public function getTitle(): string
    {
        /** @var AdCampaign $campaign */
        $campaign = $this->getRecord();

        return $campaign->package_name.' ('.$campaign->reference().')';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pay')
                ->label('Pay now')
                ->icon('heroicon-o-credit-card')
                ->color('warning')
                ->url(fn (AdCampaign $record): string => $record->statusPath(), shouldOpenInNewTab: true)
                ->visible(fn (AdCampaign $record): bool => $record->state() === AdCampaign::AWAITING_PAYMENT),
            Action::make('artwork')
                ->label('Replace artwork')
                ->icon('heroicon-o-photo')
                ->color(fn (AdCampaign $record): string => $record->state() === AdCampaign::CHANGES_NEEDED ? 'danger' : 'gray')
                ->modalHeading('Replace the artwork')
                ->modalDescription('The new version is checked before it shows, the same way the first one was.')
                ->modalSubmitActionLabel('Send for review')
                ->form(fn (AdCampaign $record): array => CampaignUi::artworkForm($record))
                ->action(function (AdCampaign $record, array $data): void {
                    if (CampaignUi::saveArtwork($record, $data)) {
                        $this->record = $record->refresh();
                    }
                })
                ->visible(fn (AdCampaign $record): bool => $record->canReplaceArtwork()),
            Action::make('again')
                ->label('Book again')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->url(fn (AdCampaign $record): string => '/advertise?package='.urlencode($record->package_code).'#book', shouldOpenInNewTab: true)
                ->visible(fn (AdCampaign $record): bool => $record->state() === AdCampaign::ENDED),
            Action::make('report')
                ->label('Download report')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn (AdCampaign $record) => CampaignUi::download($record))
                ->visible(fn (AdCampaign $record): bool => $record->starts_at !== null),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [PerformanceStats::class];
    }

    protected function getFooterWidgets(): array
    {
        return [ImpressionsChart::class, ClicksChart::class, DailyFigures::class];
    }

    public function getFooterWidgetsColumns(): int|string|array
    {
        return 2;
    }
}
