<?php

namespace App\Domains\Aggregation\Services;

use App\Domains\Social\Flyers\RemoteImage;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps our own copy of the PDF notice or flyer image that came with an
 * aggregated vacancy, under `job-media/` on the public disk.
 *
 * Councils and banks publish many vacancies as a PDF or a flyer picture rather
 * than as text. Showing it from our own storage means the job page works even
 * when the source blocks hotlinking or takes the file down, and a PDF can be
 * drawn in the page (a browser will not let a page read a PDF from another
 * site). Files are named by a hash of the address they came from, so a re-scrape
 * finds the copy instead of downloading again.
 *
 * A copy is referred to by its path on this site (`/storage/job-media/...`), not
 * a full address: the stored link then survives a change of domain.
 */
class ListingMedia
{
    public const DIRECTORY = 'job-media';

    private const MAX_PDF_BYTES = 8 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

    public function __construct(private readonly RemoteImage $remote) {}

    /**
     * Copy the PDF at $url into our storage (downloading it unless $bytes is
     * already in hand). Null when it cannot be fetched or is not a PDF.
     *
     * @return array{url: string, bytes: string}|null
     */
    public function pdf(string $url, ?string $bytes = null): ?array
    {
        $path = self::pathFor($url, 'pdf');
        $disk = Storage::disk('public');

        if ($bytes === null && $disk->exists($path)) {
            $bytes = (string) $disk->get($path);
        } else {
            $bytes ??= $this->remote->fetchPdf($url, self::MAX_PDF_BYTES);

            if ($bytes === null || strlen($bytes) > self::MAX_PDF_BYTES || ! self::looksLikePdf($bytes)) {
                return null;
            }

            if (! $disk->put($path, $bytes)) {
                return null;
            }
        }

        return ['url' => self::publicPath($path), 'bytes' => $bytes];
    }

    /**
     * Copy the image at $url into our storage and return our address for it.
     * Null when it cannot be fetched, is not a picture, or is smaller than
     * $minSide pixels on either side (an icon or a logo, not a flyer).
     */
    public function image(string $url, int $minSide = 0): ?string
    {
        if (self::isOwn($url)) {
            return $url;
        }

        $disk = Storage::disk('public');

        foreach (['jpg', 'png', 'webp'] as $extension) {
            $path = self::pathFor($url, $extension);

            if ($disk->exists($path)) {
                return self::publicPath($path);
            }
        }

        $image = $this->remote->fetch($url, self::MAX_IMAGE_BYTES);

        if ($image === null || min($image['width'], $image['height']) < $minSide) {
            return null;
        }

        $path = self::pathFor($url, $image['extension']);

        return $disk->put($path, $image['bytes']) ? self::publicPath($path) : null;
    }

    /** Whether the link already points at one of our own copies. */
    public static function isOwn(?string $url): bool
    {
        return str_starts_with((string) $url, self::publicPath(self::DIRECTORY).'/') && ! str_contains((string) $url, '..');
    }

    /** The disk path of one of our own copies, or null for any other link. */
    public static function diskPath(?string $url): ?string
    {
        return self::isOwn($url) ? self::DIRECTORY.substr((string) $url, strlen(self::publicPath(self::DIRECTORY))) : null;
    }

    /** `/storage/job-media/ab/<hash>.pdf` for a path on the public disk. */
    private static function publicPath(string $path): string
    {
        $base = trim((string) parse_url((string) Storage::disk('public')->url(''), PHP_URL_PATH), '/');

        return '/'.($base !== '' ? $base.'/' : '').ltrim($path, '/');
    }

    public static function looksLikePdf(string $bytes): bool
    {
        return str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-');
    }

    /** `job-media/ab/<sha1 of the address>.pdf`: spread over folders so none grows huge. */
    private static function pathFor(string $url, string $extension): string
    {
        $hash = sha1($url);

        return self::DIRECTORY.'/'.substr($hash, 0, 2).'/'.$hash.'.'.$extension;
    }
}
