<?php

namespace App\Domains\Social\Flyers;

use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Support\PublicSector;
use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Loads a company's logo for a flyer. Like the site, only an https logo is
 * used. The file is fetched once and kept on a private disk; a logo that
 * cannot be fetched or read is remembered for a while so a dead host does not
 * slow every flyer down, and the flyer shows the initials tile instead.
 */
class CompanyLogo
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF];

    public function __construct(private readonly RemoteImage $images) {}

    /** The logo flattened on white and trimmed, or null when there is none to show. */
    public function for(?Company $company): ?GdImage
    {
        $url = trim((string) $company?->logo_url);

        if ($url === '' || preg_match('#^https://#i', $url) !== 1) {
            // A public sector employer without a logo carries the coat of arms.
            $emblem = PublicSector::logoFor($company);
            $bytes = $emblem !== null ? @file_get_contents(public_path(ltrim($emblem, '/'))) : false;

            return is_string($bytes) ? $this->decode($bytes) : null;
        }

        $hash = sha1($url);
        $missKey = 'social:flyers:logo-miss:'.$hash;

        if (Cache::has($missKey)) {
            return null;
        }

        $disk = Storage::disk((string) config('social.flyers.logo_cache_disk', 'local'));
        $path = 'social/logo-cache/'.$hash;

        try {
            $bytes = $disk->exists($path) && $disk->lastModified($path) > now()->subDays(30)->getTimestamp()
                ? $disk->get($path)
                : null;

            if ($bytes === null) {
                $bytes = $this->images->fetch($url, self::MAX_BYTES, self::TYPES)['bytes'] ?? null;

                if ($bytes !== null) {
                    $disk->put($path, $bytes);
                }
            }

            $image = $bytes === null ? null : $this->decode($bytes);
        } catch (Throwable) {
            $image = null;
        }

        if ($image === null) {
            Cache::put($missKey, true, now()->addHours(12));
        }

        return $image;
    }

    private function decode(string $bytes): ?GdImage
    {
        $info = $this->images->inspect($bytes, self::TYPES);

        if ($info === null || $info['width'] < 24 || $info['height'] < 24 || $info['width'] * $info['height'] > 12_000_000) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);

        if ($source === false) {
            return null;
        }

        // Flatten on white (the tile it sits on), then trim the empty border
        // most logo files carry so the mark fills the tile.
        $flat = imagecreatetruecolor($info['width'], $info['height']);
        imagefilledrectangle($flat, 0, 0, $info['width'], $info['height'], imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $source, 0, 0, 0, 0, $info['width'], $info['height']);

        $trimmed = @imagecropauto($flat, IMG_CROP_THRESHOLD, 0.04, 0xFFFFFF);

        if ($trimmed !== false && imagesx($trimmed) >= 16 && imagesy($trimmed) >= 16) {
            return $trimmed;
        }

        return $flat;
    }
}
