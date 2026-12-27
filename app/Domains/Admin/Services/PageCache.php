<?php

namespace App\Domains\Admin\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The public pages are cached whole in the file store (CachePublicPage). Their
 * keys are hashes of the URL, so there is nothing to enumerate: clearing means
 * flushing that store.
 */
class PageCache
{
    public function flush(): bool
    {
        try {
            return Cache::store('file')->flush();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
