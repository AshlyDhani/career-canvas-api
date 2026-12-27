<?php

namespace App\Domains\Seo\Support;

/**
 * The "prove you own this site" codes the search engines' webmaster tools
 * hand out, printed as meta tags in the head of every page.
 */
final class Verification
{
    /** Setting => the meta tag name that service looks for. */
    public const SERVICES = [
        'google' => 'google-site-verification',
        'bing' => 'msvalidate.01',
        'yandex' => 'yandex-verification',
        'pinterest' => 'p:domain_verify',
        'facebook' => 'facebook-domain-verification',
    ];

    /** @return array<string, string> meta name => content, for the codes that are set */
    public static function tags(): array
    {
        $tags = [];
        foreach (self::SERVICES as $service => $name) {
            $code = self::code((string) config("seo.verification.{$service}"));
            if ($code !== '') {
                $tags[$name] = $code;
            }
        }

        return $tags;
    }

    /**
     * The code itself. People paste the whole tag the service shows them
     * (<meta name="..." content="CODE" />), so the content is picked out of it.
     */
    public static function code(?string $input): string
    {
        $input = trim((string) $input);

        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $input, $match) === 1) {
            $input = trim($match[1]);
        }

        return preg_match('/^[A-Za-z0-9_\-=.+\/]{4,200}$/', $input) === 1 ? $input : '';
    }
}
