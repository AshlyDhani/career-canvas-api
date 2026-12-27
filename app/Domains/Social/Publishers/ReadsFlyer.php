<?php

namespace App\Domains\Social\Publishers;

use App\Domains\Social\Models\SocialPost;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Gets at the flyer image of a post: the stored file when there is one, else its URL. */
trait ReadsFlyer
{
    /** The flyer's bytes from the disk it was saved on, or null when it is not there. */
    protected function flyerFile(SocialPost $post): ?string
    {
        if (blank($post->flyer_path)) {
            return null;
        }

        try {
            $disk = Storage::disk((string) config('social.flyers.disk', 'public'));

            return $disk->exists($post->flyer_path) ? $disk->get($post->flyer_path) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The flyer's bytes, from the disk or, failing that, from its URL.
     *
     * @throws PublishFailed when there is no image to send
     */
    protected function flyerBytes(SocialPost $post): string
    {
        $bytes = $this->flyerFile($post);

        if ($bytes === null && filled($post->flyer_url)) {
            try {
                $response = Http::timeout(20)->get($post->flyer_url);
                $bytes = $response->successful() ? $response->body() : null;
            } catch (Throwable) {
                $bytes = null;
            }
        }

        if ($bytes === null || $bytes === '') {
            throw new PublishFailed('The flyer image could not be read.');
        }

        return $bytes;
    }

    protected function flyerFilename(SocialPost $post): string
    {
        $name = basename((string) parse_url((string) ($post->flyer_path ?: $post->flyer_url), PHP_URL_PATH));

        return $name !== '' ? $name : 'flyer.png';
    }
}
