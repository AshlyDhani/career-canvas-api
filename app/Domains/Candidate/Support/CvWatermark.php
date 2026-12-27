<?php

namespace App\Domains\Candidate\Support;

use App\Domains\Monetization\Models\CvOrder;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The small "made with" line at the foot of a CV built for free. It is the
 * nudge towards the paid CV services: anyone who has paid for a CV writing
 * package (same email as their account) gets clean PDFs.
 *
 * `CV_WATERMARK=false` switches it off for everyone.
 */
final class CvWatermark
{
    /** Should this person's builder PDFs carry the line? */
    public static function appliesTo(?User $user): bool
    {
        if (! config('site.cv.watermark', true)) {
            return false;
        }

        if ($user === null) {
            return true;
        }

        return ! CvOrder::query()
            ->where('status', CvOrder::PAID)
            ->whereRaw('lower(email) = ?', [Str::lower(trim((string) $user->email))])
            ->exists();
    }

    /** The line itself, for example "Created with the free Zimbabwe Jobs CV builder · zimbabwejobs.co.zw". */
    public static function text(): string
    {
        $custom = trim((string) config('site.cv.watermark_text'));
        if ($custom !== '') {
            return $custom;
        }

        $host = preg_replace('/^www\./i', '', (string) parse_url((string) config('seo.frontend_url'), PHP_URL_HOST));

        return 'Created with the free '.config('seo.site.name').' CV builder'.($host !== '' ? ' · '.$host : '');
    }
}
