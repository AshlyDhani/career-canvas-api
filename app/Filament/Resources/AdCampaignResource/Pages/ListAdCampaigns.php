<?php

namespace App\Filament\Resources\AdCampaignResource\Pages;

use App\Domains\Advertising\Models\AdCampaign;
use App\Filament\Resources\AdCampaignResource;
use Filament\Actions\Action;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListAdCampaigns extends ListRecords
{
    protected static string $resource = AdCampaignResource::class;

    public function mount(): void
    {
        parent::mount();

        AdCampaignResource::syncRunning();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')
                ->label('See the Advertise page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url('/advertise', shouldOpenInNewTab: true),
        ];
    }

    /** The queues the office works through, in the order they need attention. */
    public function getTabs(): array
    {
        $tab = fn (string $label, string $state): Tab => Tab::make($label)
            ->modifyQueryUsing(fn (Builder $query) => $query->inState($state))
            ->badge(AdCampaign::query()->inState($state)->count() ?: null);

        return [
            'all' => Tab::make('All'),
            'review' => $tab('To review', AdCampaign::IN_REVIEW),
            'unpaid' => $tab('Awaiting payment', AdCampaign::AWAITING_PAYMENT),
            'changes' => $tab('Sent back', AdCampaign::CHANGES_NEEDED),
            'live' => $tab('Live', AdCampaign::LIVE),
            'scheduled' => $tab('Scheduled', AdCampaign::SCHEDULED),
            'ended' => $tab('Ended', AdCampaign::ENDED),
        ];
    }
}
