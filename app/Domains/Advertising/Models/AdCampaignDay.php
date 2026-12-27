<?php

namespace App\Domains\Advertising\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One day of one booking's figures. Written by CampaignStats, which adds what
 * the promotion counted since it last looked. `day` is a plain Y-m-d string
 * in the site's local time (config advertising.timezone).
 */
class AdCampaignDay extends Model
{
    protected $fillable = ['ad_campaign_id', 'day', 'views', 'clicks'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['views' => 'integer', 'clicks' => 'integer'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdCampaign::class, 'ad_campaign_id');
    }

    /** `day` as Y-m-d whatever the database hands back. */
    public function getDayAttribute(?string $value): string
    {
        return substr((string) $value, 0, 10);
    }

    public function ctr(): ?float
    {
        return $this->views > 0 ? round($this->clicks / $this->views * 100, 2) : null;
    }
}
