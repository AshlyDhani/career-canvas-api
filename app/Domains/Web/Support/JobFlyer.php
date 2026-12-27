<?php

namespace App\Domains\Web\Support;

use App\Domains\Aggregation\Services\ListingMedia;
use App\Domains\Jobs\Models\Job;

/**
 * The flyer picture or PDF notice a job page shows above its description.
 *
 * `job_listings.flyer_url` holds one of three things: our own copy of a source's
 * flyer or PDF (`/storage/job-media/...`, see ListingMedia), an employer's upload
 * on this site, or a picture still served by the source site. Only https and
 * our own files are shown. A PDF is drawn in the page by `job-pdf.js`, which
 * can only read a file from this site, so a PDF that lives elsewhere is offered
 * as a link instead.
 */
final class JobFlyer
{
    /**
     * @return array{kind: 'image'|'pdf', url: string, embed: bool}|null
     */
    public static function for(Job $job): ?array
    {
        $url = trim((string) $job->flyer_url);

        if ($url === '') {
            return null;
        }

        $own = ListingMedia::isOwn($url) || self::isOwnUpload($url);

        if (! $own && preg_match('#^https://#i', $url) !== 1) {
            return null;
        }

        // Our own files are addressed by path, so they load from whichever
        // domain the page itself is being served on.
        if ($own && preg_match('#^https?://#i', $url) === 1) {
            $url = (string) parse_url($url, PHP_URL_PATH);
        }

        $isPdf = preg_match('/\.pdf$/i', (string) parse_url($url, PHP_URL_PATH)) === 1;

        return ['kind' => $isPdf ? 'pdf' : 'image', 'url' => $url, 'embed' => $isPdf && $own];
    }

    /** An employer's uploaded flyer: a full address on this site's public storage. */
    private static function isOwnUpload(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (! is_string($host) || ! str_starts_with($path, '/storage/') || str_contains($path, '..')) {
            return false;
        }

        foreach ([config('app.url'), config('seo.frontend_url'), request()->getSchemeAndHttpHost()] as $ours) {
            if (strcasecmp($host, (string) parse_url((string) $ours, PHP_URL_HOST)) === 0) {
                return true;
            }
        }

        return false;
    }
}
