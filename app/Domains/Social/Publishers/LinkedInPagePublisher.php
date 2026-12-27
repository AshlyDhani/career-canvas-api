<?php

namespace App\Domains\Social\Publishers;

use App\Domains\Social\Models\SocialPost;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Posts a flyer to the LinkedIn Company Page, as the organization. Three calls
 * (Community Management API, versioned "rest" endpoints):
 *
 *   1. POST /rest/images?action=initializeUpload   owner = the organization
 *      answers with an upload URL and an image URN
 *   2. PUT  {uploadUrl}                             the image bytes
 *   3. POST /rest/posts                             author = the organization,
 *      content.media.id = the image URN; the post id comes back in x-restli-id
 *
 * References: learn.microsoft.com/linkedin/marketing/community-management/shares/images-api
 * and .../shares/posts-api. It needs an access token with w_organization_social
 * from an admin of the page (LINKEDIN_ORGANIZATION_ID, LINKEDIN_ACCESS_TOKEN).
 */
class LinkedInPagePublisher implements Publisher
{
    use ReadsFlyer;

    private const API = 'https://api.linkedin.com/rest';

    public function platform(): string
    {
        return SocialPost::LINKEDIN;
    }

    public function isConfigured(): bool
    {
        return filled(config('social.platforms.linkedin.organization_id')) && filled(config('social.platforms.linkedin.token'));
    }

    public function publish(SocialPost $post): PublishedPost
    {
        $owner = 'urn:li:organization:'.config('social.platforms.linkedin.organization_id');
        $bytes = $this->flyerBytes($post);

        try {
            $init = $this->api()->post(self::API.'/images?action=initializeUpload', [
                'initializeUploadRequest' => ['owner' => $owner],
            ]);
            $uploadUrl = $init->json('value.uploadUrl');
            $image = $init->json('value.image');

            if ($init->failed() || blank($uploadUrl) || blank($image)) {
                throw new PublishFailed('LinkedIn would not accept an image upload: '.$this->reason($init));
            }

            $upload = Http::timeout(60)
                ->withToken((string) config('social.platforms.linkedin.token'))
                ->withBody($bytes, 'application/octet-stream')
                ->put($uploadUrl);

            if ($upload->failed()) {
                throw new PublishFailed('LinkedIn rejected the image: '.$this->reason($upload));
            }

            $created = $this->api()->post(self::API.'/posts', [
                'author' => $owner,
                'commentary' => self::littleText((string) $post->caption),
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                    'targetEntities' => [],
                    'thirdPartyDistributionChannels' => [],
                ],
                'content' => [
                    'media' => [
                        'id' => $image,
                        'altText' => mb_substr('Job flyer: '.($post->job?->title ?? 'vacancy'), 0, 300),
                    ],
                ],
                'lifecycleState' => 'PUBLISHED',
                'isReshareDisabledByAuthor' => false,
            ]);
        } catch (ConnectionException $e) {
            throw new PublishFailed('LinkedIn could not be reached: '.$e->getMessage(), previous: $e);
        }

        $id = (string) ($created->header('x-restli-id') ?: $created->json('id'));

        if ($created->failed() || $id === '') {
            throw new PublishFailed('LinkedIn refused the post: '.$this->reason($created));
        }

        return new PublishedPost($id, 'https://www.linkedin.com/feed/update/'.$id.'/');
    }

    /**
     * Post text is "little text": these characters are syntax there, so plain
     * text has to escape them with a backslash. `#` is left alone so hashtags
     * still work.
     */
    public static function littleText(string $text): string
    {
        return preg_replace('/([\\\\|{}@\[\]()<>*_~])/u', '\\\\$1', $text) ?? $text;
    }

    /** Requests to the versioned API carry the version month and the Rest.li protocol header. */
    private function api(): PendingRequest
    {
        return Http::timeout(30)->acceptJson()->asJson()
            ->withToken((string) config('social.platforms.linkedin.token'))
            ->withHeaders([
                'LinkedIn-Version' => self::version(),
                'X-Restli-Protocol-Version' => '2.0.0',
            ]);
    }

    /**
     * The API version month (YYYYMM). LinkedIn retires versions after about a
     * year, so the default follows the calendar, two months back so the month
     * is sure to have been released; LINKEDIN_API_VERSION pins one instead.
     */
    public static function version(): string
    {
        $pinned = preg_replace('/\D/', '', (string) config('social.platforms.linkedin.version'));

        return strlen((string) $pinned) === 6 ? (string) $pinned : now()->subMonthsNoOverflow(2)->format('Ym');
    }

    private function reason(Response $response): string
    {
        return (string) ($response->json('message') ?: 'HTTP '.$response->status());
    }
}
