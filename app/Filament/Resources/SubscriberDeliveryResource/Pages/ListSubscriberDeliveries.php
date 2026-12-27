<?php

namespace App\Filament\Resources\SubscriberDeliveryResource\Pages;

use App\Domains\Shared\Models\SubscriberDelivery;
use App\Filament\Resources\SubscriberDeliveryResource;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSubscriberDeliveries extends ListRecords
{
    protected static string $resource = SubscriberDeliveryResource::class;

    public function getTabs(): array
    {
        $failed = SubscriberDelivery::query()->where('status', SubscriberDelivery::FAILED)->where('created_at', '>=', now()->subDays(7))->count();

        return [
            'all' => Tab::make('All'),
            'newsletters' => Tab::make('Newsletters')->modifyQueryUsing(fn (Builder $query) => $query->where('kind', SubscriberDelivery::DIGEST)),
            'failed' => Tab::make('Failed')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', SubscriberDelivery::FAILED))
                ->badge($failed ?: null)
                ->badgeColor('danger'),
        ];
    }
}
