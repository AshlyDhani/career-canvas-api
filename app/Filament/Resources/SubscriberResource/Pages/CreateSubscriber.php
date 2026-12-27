<?php

namespace App\Filament\Resources\SubscriberResource\Pages;

use App\Domains\Shared\Models\Subscriber;
use App\Filament\Resources\SubscriberResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateSubscriber extends CreateRecord
{
    protected static string $resource = SubscriberResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // The manage/unsubscribe key: generated, never typed or shown.
        $data['token'] = Str::random(40);
        $data['source'] = Subscriber::SOURCE_ADMIN;

        return self::normalise($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalise(array $data): array
    {
        foreach (['hubs', 'categories', 'locations'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = Subscriber::slugList($data[$key]);
            }
        }

        if (array_key_exists('is_active', $data)) {
            $data['unsubscribed_at'] = $data['is_active'] ? null : now();
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
