<?php

namespace App\Filament\Resources\SubscriberResource\Widgets;

use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Services\WhatsAppSender;
use App\Filament\Resources\SubscriberDeliveryResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The size of the job-alert list and what was sent lately, above the Subscribers table. */
class SubscriberStats extends StatsOverviewWidget
{
    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $active = fn (string $channel): int => Subscriber::query()->where('channel', $channel)->where('is_active', true)->count();
        $email = $active(Subscriber::EMAIL);
        $whatsapp = $active(Subscriber::WHATSAPP);
        $new = Subscriber::query()->where('created_at', '>=', now()->subDays(7))->count();
        $left = Subscriber::query()->where('unsubscribed_at', '>=', now()->subDays(30))->count();

        $week = SubscriberDelivery::query()->where('kind', SubscriberDelivery::DIGEST)->where('created_at', '>=', now()->subDays(7));
        $sent = (clone $week)->where('status', SubscriberDelivery::SENT)->count();
        $failed = (clone $week)->where('status', SubscriberDelivery::FAILED)->count();

        return [
            Stat::make('Email subscribers', number_format($email))
                ->description('Active on the list')
                ->icon('heroicon-o-envelope'),
            Stat::make('WhatsApp subscribers', number_format($whatsapp))
                ->description(app(WhatsAppSender::class)->configured() ? 'Active on the list' : 'Saved. WhatsApp sending is not connected yet')
                ->icon('heroicon-o-chat-bubble-left-ellipsis'),
            Stat::make('New in 7 days', number_format($new))
                ->description(number_format($left).' unsubscribed in 30 days')
                ->icon('heroicon-o-user-plus')
                ->color($new > 0 ? 'success' : 'gray'),
            Stat::make('Alerts sent in 7 days', number_format($sent))
                ->description($failed > 0 ? number_format($failed).' failed. Open the send log' : 'None failed')
                ->icon('heroicon-o-paper-airplane')
                ->color($failed > 0 ? 'danger' : 'gray')
                ->url(SubscriberDeliveryResource::getUrl('index')),
        ];
    }

    protected function getColumns(): int
    {
        return 4;
    }
}
