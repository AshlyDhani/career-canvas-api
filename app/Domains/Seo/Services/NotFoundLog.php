<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Models\NotFoundHit;
use App\Domains\Seo\Support\SeoPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Counts the addresses that answered "not found", so an admin can see which
 * dead links people (and search engines) still follow and redirect them.
 *
 * One row per address, however often it is asked for. Probes for other
 * software (wp-login.php, .env) and missing files are not real pages and are
 * left out, and the table is capped so a crawler gone wrong cannot fill it.
 */
class NotFoundLog
{
    /** Rows kept at most. Past this, only addresses already listed keep counting. */
    public const CAP = 5000;

    /** Rows not seen for this many days are removed by prune(). */
    public const KEEP_DAYS = 60;

    private const COUNT_KEY = 'seo.not_found.count';

    /** File endings that are never pages of this site. */
    private const JUNK_ENDINGS = '/\.(php\d?|aspx?|jsp|cgi|env|git|sql|bak|old|zip|gz|tar|rar|log|ini|yml|yaml|json|xml|txt|map|css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|mp4|pdf)$/i';

    /** Path fragments only scanners ask for. */
    private const JUNK_PARTS = ['wp-', 'wordpress', 'phpmyadmin', 'cgi-bin', '.well-known', 'vendor/', 'node_modules', '/.', 'xmlrpc', 'autodiscover'];

    public function record(string $path, ?string $referrer = null): void
    {
        $path = SeoPath::normalize($path);

        if (! $this->worthKeeping($path)) {
            return;
        }

        try {
            $seen = NotFoundHit::query()->where('path', $path)->toBase()->update([
                'hits' => DB::raw('hits + 1'),
                'last_seen_at' => now(),
            ]);

            if ($seen > 0 || $this->full()) {
                return;
            }

            NotFoundHit::create([
                'path' => $path,
                'hits' => 1,
                'referrer' => $this->cleanReferrer($referrer),
                'last_seen_at' => now(),
            ]);
            Cache::forget(self::COUNT_KEY);
        } catch (Throwable) {
            // Two visitors hitting a new dead link at once, or no table yet:
            // the page they asked for is still "not found", which is all that matters.
        }
    }

    public function worthKeeping(string $path): bool
    {
        if ($path === '/' || strlen($path) > 255 || SeoPath::reserved($path) || preg_match(self::JUNK_ENDINGS, $path) === 1) {
            return false;
        }

        $lower = strtolower($path);
        foreach (self::JUNK_PARTS as $part) {
            if (str_contains($lower, $part)) {
                return false;
            }
        }

        // Anything but letters, digits and the usual URL punctuation is an attack string, not a link.
        return preg_match('#^[\pL\pN/_\-.~%+@,:()]+$#u', $path) === 1;
    }

    /** Remove addresses nobody asked for lately. Returns how many went. */
    public function prune(): int
    {
        try {
            $gone = NotFoundHit::query()->where('last_seen_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
            Cache::forget(self::COUNT_KEY);

            return (int) $gone;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function full(): bool
    {
        return (int) Cache::remember(self::COUNT_KEY, 600, fn (): int => NotFoundHit::query()->count()) >= self::CAP;
    }

    /** Where the visitor came from, unless that was this site's own not-found page. */
    private function cleanReferrer(?string $referrer): ?string
    {
        $referrer = trim((string) $referrer);

        return $referrer !== '' && filter_var($referrer, FILTER_VALIDATE_URL) ? mb_substr($referrer, 0, 500) : null;
    }
}
