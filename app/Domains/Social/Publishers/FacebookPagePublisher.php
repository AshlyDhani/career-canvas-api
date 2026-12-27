<?php

namespace App\Domains\Social\Publishers;

use App\Domains\Social\Models\SocialPost;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Posts a flyer to the Facebook Page as a photo with a caption:
 *
 *   POST https://graph.facebook.com/{version}/{page-id}/photos
 *        source (the image file) or url, caption, access_token
 *
 * Reference: developers.facebook.com/docs/graph-api/reference/page/photos
 * It needs a Page access token with pages_manage_posts (FACEBOOK_PAGE_ID,
 * FACEBOOK_PAGE_TOKEN). The image is uploaded from our disk when it is there,
 * so the post does not depend on Facebook being able to fetch our URL.
 */
class FacebookPagePublisher implements Publisher
{
    use ReadsFlyer;

    public function platform(): string
    {
        return SocialPost::FACEBOOK;
    }

    public function isConfigured(): bool
    {
        return filled(config('social.platforms.facebook.page_id')) && filled(config('social.platforms.facebook.token'));
    }

    public function publish(SocialPost $post): PublishedPost
    {
        $pageId = (string) config('social.platforms.facebook.page_id');
        $version = trim((string) config('social.platforms.facebook.version', 'v23.0'), '/');
        $endpoint = "https://graph.facebook.com/{$version}/{$pageId}/photos";

        $fields = [
            'caption' => (string) $post->caption,
            'access_token' => (string) config('social.platforms.facebook.token'),
        ];

        try {
            $file = $this->flyerFile($post);

            if ($file !== null) {
                $response = Http::timeout(60)->acceptJson()
                    ->attach('source', $file, $this->flyerFilename($post))
                    ->post($endpoint, $fields);
            } elseif (filled($post->flyer_url)) {
                $response = Http::timeout(60)->acceptJson()->asForm()
                    ->post($endpoint, $fields + ['url' => $post->flyer_url]);
            } else {
                throw new PublishFailed('This post has no flyer image.');
            }
        } catch (ConnectionException $e) {
            throw new PublishFailed('Facebook could not be reached: '.$e->getMessage(), previous: $e);
        }

        if ($response->failed() || blank($response->json('id'))) {
            $message = $response->json('error.message') ?: 'HTTP '.$response->status();
            $code = $response->json('error.code');

            throw new PublishFailed('Facebook refused the post: '.$message.($code ? " (code {$code})" : ''));
        }

        // A Page photo answers with the photo id and the id of the feed post it made.
        $id = (string) ($response->json('post_id') ?: $response->json('id'));

        return new PublishedPost($id, 'https://www.facebook.com/'.$id);
    }
}
