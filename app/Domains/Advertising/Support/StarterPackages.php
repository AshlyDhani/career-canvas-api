<?php

namespace App\Domains\Advertising\Support;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Advertising\Models\AdPackage;

/**
 * The advert packages the site starts with. Installed once by the migration
 * that creates the table, and again on request with
 * `php artisan advertising:install`. One that is already there (edited or not)
 * is left alone, so nothing an admin changed is overwritten.
 *
 * The prices are a starting point only: set your own in the admin (Sales,
 * Advert packages) before you send clients to /advertise.
 */
final class StarterPackages
{
    /** @return int how many were added */
    public static function install(): int
    {
        $added = 0;

        foreach (self::all() as $position => $package) {
            if (AdPackage::where('code', $package['code'])->exists()) {
                continue;
            }

            AdPackage::create($package + ['position' => $position + 1, 'is_active' => true]);
            $added++;
        }

        return $added;
    }

    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $reporting = ['Daily impressions and clicks in your dashboard', 'Performance report to download as a PDF'];

        return [
            [
                'code' => 'top-banner',
                'name' => 'Top banner',
                'tagline' => 'The first thing visitors see',
                'description' => 'A wide banner in the top banner space of the home page, the job listings, every job page, the company pages and the blog. On phones your mobile banner shows in its place.',
                'kind' => Promotion::KIND_IMAGE,
                'shape' => 'leaderboard',
                'positions' => [],
                'features' => array_merge([
                    'Top banner space across the whole site',
                    'Desktop and mobile artwork, each shown where it fits',
                    'Links to your website, WhatsApp or landing page',
                ], $reporting),
                'prices' => [7 => 4000, 14 => 7000, 30 => 12000, 90 => 30000],
                'slots' => 3,
                'is_popular' => true,
            ],
            [
                'code' => 'sidebar-box',
                'name' => 'Sidebar box',
                'tagline' => 'Beside the jobs people are reading',
                'description' => 'A 300 x 250 box in the sidebar of the job listings and of every job page, next to the vacancy a visitor is reading.',
                'kind' => Promotion::KIND_IMAGE,
                'shape' => 'sidebar',
                'positions' => [],
                'features' => array_merge([
                    'Sidebar of the job listings and every job page',
                    'One 300 x 250 artwork',
                    'Links to your website, WhatsApp or landing page',
                ], $reporting),
                'prices' => [7 => 2500, 14 => 4500, 30 => 8000, 90 => 20000],
                'slots' => 2,
                'is_popular' => false,
            ],
            [
                'code' => 'sponsored-card',
                'name' => 'Sponsored card',
                'tagline' => 'Inside the job feed, no design needed',
                'description' => 'Your logo, a headline, one line of text and a button, shown between the job cards in the listings and inside job pages. We lay it out for you, so no artwork is needed.',
                'kind' => Promotion::KIND_CARD,
                'shape' => 'native',
                'positions' => [],
                'features' => array_merge([
                    'Between job cards and inside job pages',
                    'Logo, headline, text and button: no designer needed',
                    'Reads well on every screen size',
                ], $reporting),
                'prices' => [7 => 2000, 14 => 3500, 30 => 6000, 90 => 15000],
                'slots' => 4,
                'is_popular' => false,
            ],
        ];
    }
}
