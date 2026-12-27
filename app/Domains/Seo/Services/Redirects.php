<?php

namespace App\Domains\Seo\Services;

use App\Domains\Seo\Models\SeoRedirect;
use App\Domains\Seo\Support\SeoPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The admin's redirects (seo_redirects), matched against a requested path.
 *
 * The active rows are read once and cached, so checking a request costs one
 * cache lookup. An exact address wins over a "/old/*" prefix, and of two
 * prefixes the longer one wins.
 */
class Redirects
{
    public const CACHE_KEY = 'seo.redirects.v1';

    /** @var array{exact: array<string, array{id: int, to: ?string, code: int}>, prefix: array<string, array{id: int, to: ?string, code: int}>}|null */
    private ?array $map = null;

    /**
     * @return array{exact: array<string, array{id: int, to: ?string, code: int}>, prefix: array<string, array{id: int, to: ?string, code: int}>}
     */
    public function all(): array
    {
        if ($this->map !== null) {
            return $this->map;
        }

        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached) && isset($cached['exact'], $cached['prefix'])) {
                return $this->map = $cached;
            }

            $map = ['exact' => [], 'prefix' => []];
            foreach (SeoRedirect::query()->where('is_active', true)->get(['id', 'from_path', 'to_url', 'status_code']) as $row) {
                $rule = ['id' => (int) $row->id, 'to' => $row->to_url, 'code' => (int) $row->status_code];

                if (str_ends_with($row->from_path, '/*')) {
                    $map['prefix'][substr($row->from_path, 0, -1)] = $rule;
                } else {
                    $map['exact'][$row->from_path] = $rule;
                }
            }

            // Longest prefix first, so /blog/2020/* beats /blog/*.
            uksort($map['prefix'], fn (string $a, string $b): int => strlen($b) <=> strlen($a));

            Cache::forever(self::CACHE_KEY, $map);

            return $this->map = $map;
        } catch (Throwable) {
            return ['exact' => [], 'prefix' => []];
        }
    }

    /**
     * The rule for a requested path, or null.
     *
     * @return array{id: int, to: ?string, code: int}|null
     */
    public function match(string $path): ?array
    {
        $map = $this->all();

        if ($map['exact'] === [] && $map['prefix'] === []) {
            return null;
        }

        $path = SeoPath::normalize($path);

        if (isset($map['exact'][$path])) {
            return $map['exact'][$path];
        }

        foreach ($map['prefix'] as $prefix => $rule) {
            if (str_starts_with($path.'/', $prefix)) {
                return $rule;
            }
        }

        return null;
    }

    /** Count a visit that was forwarded. Never throws: the visitor is on their way. */
    public function hit(int $id): void
    {
        try {
            SeoRedirect::query()->whereKey($id)->toBase()->update([
                'hits' => DB::raw('hits + 1'),
                'last_hit_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function forget(): void
    {
        $this->map = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
