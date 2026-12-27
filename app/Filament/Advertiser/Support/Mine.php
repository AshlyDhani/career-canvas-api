<?php

namespace App\Filament\Advertiser\Support;

use App\Domains\Advertising\Models\AdCampaign;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Only my own bookings", in one place: every screen and every widget of the
 * advertiser dashboard reads its bookings through here.
 */
final class Mine
{
    /** The signed-in person's bookings. Matches nothing when nobody is signed in. */
    public static function campaigns(): Builder
    {
        return AdCampaign::query()->where('user_id', (int) (auth()->id() ?? 0));
    }

    /**
     * The bookings a widget may read: the one on the page when there is one
     * (and it is the viewer's, or the viewer is an admin), otherwise all of
     * the viewer's own.
     *
     * @return list<int>
     */
    public static function ids(?Model $record = null): array
    {
        if ($record instanceof AdCampaign) {
            return self::mayRead($record) ? [(int) $record->getKey()] : [];
        }

        return self::campaigns()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public static function mayRead(AdCampaign $campaign): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || (int) $campaign->user_id === (int) $user->getKey());
    }
}
