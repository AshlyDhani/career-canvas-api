<?php

namespace App\Domains\Social\Flyers;

use Closure;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Fetches an image (or, with fetchPdf, a PDF) named by a URL that came from
 * outside (an employer's flyer, a logo or vacancy notice found on a source
 * listing) without trusting the URL.
 *
 * Only https on port 443 is followed, the host must resolve to public
 * addresses (so a link cannot point this server at itself or its network),
 * redirects are followed by hand with the same checks at every hop, the body is
 * capped in size, and what comes back must really be an image of an accepted
 * kind. Files that live on this app's own public disk are read straight from
 * the disk.
 */
class RemoteImage
{
    private const MAX_REDIRECTS = 3;

    private const USER_AGENT = 'Mozilla/5.0 (compatible; image-fetch/1.0)';

    private const MAX_PIXELS = 40_000_000;

    private const EXTENSIONS = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_GIF => 'gif',
    ];

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  host name to IP addresses; DNS when null
     */
    public function __construct(private readonly ?Closure $resolver = null) {}

    /**
     * @param  list<int>  $types  accepted IMAGETYPE_* constants
     * @return array{bytes: string, type: int, extension: string, mime: string, width: int, height: int}|null
     */
    public function fetch(?string $url, int $maxBytes, array $types = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP]): ?array
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > 2000) {
            return null;
        }

        $bytes = $this->fromOwnDisk($url, $maxBytes) ?? $this->download($url, $maxBytes);

        return $bytes === null ? null : $this->inspect($bytes, $types);
    }

    /**
     * @param  list<int>  $types
     * @return array{bytes: string, type: int, extension: string, mime: string, width: int, height: int}|null
     */
    public function inspect(string $bytes, array $types): ?array
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info[2], $types, true) || ! isset(self::EXTENSIONS[$info[2]])) {
            return null;
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        return [
            'bytes' => $bytes,
            'type' => $info[2],
            'extension' => self::EXTENSIONS[$info[2]],
            'mime' => image_type_to_mime_type($info[2]),
            'width' => $info[0],
            'height' => $info[1],
        ];
    }

    /**
     * A file under this app's own public storage (an employer's upload) is
     * read from the disk, not fetched over HTTP from ourselves.
     */
    private function fromOwnDisk(string $url, int $maxBytes): ?string
    {
        $disk = Storage::disk('public');
        $base = '/'.trim((string) parse_url((string) $disk->url(''), PHP_URL_PATH), '/').'/';
        $parts = parse_url($url);

        if (! is_array($parts) || $base === '//' || ! str_starts_with((string) ($parts['path'] ?? ''), $base)) {
            return null;
        }

        if (isset($parts['host']) && ! in_array(strtolower($parts['host']), $this->ownHosts(), true)) {
            return null;
        }

        $path = rawurldecode(substr((string) $parts['path'], strlen($base)));

        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\')) {
            return null;
        }

        if (! $disk->exists($path) || $disk->size($path) > $maxBytes) {
            return null;
        }

        return $disk->get($path);
    }

    /** @return list<string> host names this app is served under */
    private function ownHosts(): array
    {
        $hosts = [];

        foreach ([config('app.url'), config('filesystems.disks.public.url'), config('seo.frontend_url')] as $url) {
            $host = parse_url((string) $url, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $hosts[] = strtolower($host);
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Fetch a PDF with the same safety checks as an image. Returns the bytes, or
     * null when the URL is refused, the download fails or it is not a PDF.
     */
    public function fetchPdf(?string $url, int $maxBytes, int $timeout = 20): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > 2000) {
            return null;
        }

        $bytes = $this->fromOwnDisk($url, $maxBytes)
            ?? $this->download($url, $maxBytes, 'application/pdf,*/*;q=0.5', ['application/pdf', 'application/x-pdf'], $timeout);

        return $bytes !== null && str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-') ? $bytes : null;
    }

    /**
     * @param  list<string>  $types  accepted content types besides image/* (and the generic binary ones)
     */
    private function download(string $url, int $maxBytes, string $accept = 'image/png,image/jpeg,image/webp,image/*;q=0.8', array $types = [], int $timeout = 6): ?string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $pinned = $this->vet($url);

            if ($pinned === null) {
                return null;
            }

            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'stream' => true,
                    'curl' => [CURLOPT_RESOLVE => [$pinned], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS],
                ])
                    ->withHeaders(['Accept' => $accept, 'User-Agent' => self::USER_AGENT])
                    ->connectTimeout($timeout > 6 ? 5 : 3)
                    ->timeout($timeout)
                    ->get($url);
            } catch (Throwable) {
                return null;
            }

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $next = $this->absolute($url, (string) $response->header('Location'));

                if ($next === null) {
                    return null;
                }

                $url = $next;

                continue;
            }

            if (! $response->successful()) {
                return null;
            }

            $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

            $imageWanted = $types === [];

            if ($type !== '' && ! ($imageWanted && str_starts_with($type, 'image/')) && ! in_array($type, [...$types, 'application/octet-stream', 'binary/octet-stream'], true)) {
                return null;
            }

            if ((int) $response->header('Content-Length') > $maxBytes) {
                return null;
            }

            try {
                $body = $response->toPsrResponse()->getBody();
                $bytes = '';

                while (! $body->eof()) {
                    $bytes .= $body->read(65536);

                    if (strlen($bytes) > $maxBytes) {
                        return null;
                    }
                }
            } catch (Throwable) {
                return null;
            }

            return $bytes === '' ? null : $bytes;
        }

        return null;
    }

    /**
     * Check a URL is safe to request. Returns the "host:443:ip" pin handed to
     * curl, so the address that was checked is the one that is called.
     */
    private function vet(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            return null;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));

        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return null;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolve($host);

        if ($addresses === []) {
            return null;
        }

        foreach ($addresses as $address) {
            if (! self::isPublicAddress($address)) {
                return null;
            }
        }

        $ip = $addresses[0];

        return $host.':443:'.(str_contains($ip, ':') ? '['.$ip.']' : $ip);
    }

    /** @return list<string> */
    private function resolve(string $host): array
    {
        if ($this->resolver !== null) {
            return array_values(($this->resolver)($host));
        }

        $addresses = @gethostbynamel($host) ?: [];

        if ($addresses === []) {
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (isset($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }

        return array_values($addresses);
    }

    private static function isPublicAddress(string $ip): bool
    {
        // An IPv4 address wrapped in IPv6 is judged as the IPv4 address.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) === 1) {
            $ip = $m[1];
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Carrier-grade NAT space is not public either.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($ip);

            return ! ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'));
        }

        return true;
    }

    /** Resolve a redirect target against the URL that sent it. */
    private function absolute(string $from, string $location): ?string
    {
        $location = trim($location);

        if ($location === '') {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($from);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $origin = 'https://'.$parts['host'];

        if (str_starts_with($location, '//')) {
            return 'https:'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $directory = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/') ?: '/';

        return $origin.$directory.$location;
    }
}
