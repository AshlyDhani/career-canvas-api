<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Http\Resources\PublicJobPostResource;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Seo\Support\SiteUrl;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * §5.1 PUBLIC embed endpoint - unauthenticated, wildcard-CORS (via the EmbedCors
 * middleware), rate-limited (route middleware), and edge-cacheable (Cache-Control
 * + ETag). Serves ONLY the owning employer's live/approved posts, PII-free.
 *
 * The token is opaque and revocable; an unknown/revoked token → 404.
 */
class EmbedController extends Controller
{
    /** Public cache lifetime (seconds) for the embed payload. */
    private const CACHE_SECONDS = 300;

    /** GET /api/embed/employers/{embed_token}/jobs */
    public function jobs(Request $request, string $embedToken): Response|JsonResponse
    {
        $employer = EmployerProfile::where('embed_token', $embedToken)->first();

        if ($employer === null) {
            // Do not distinguish "revoked" from "never existed".
            throw (new ModelNotFoundException)->setModel(EmployerProfile::class);
        }

        $settings = $employer->resolvedEmbedSettings();

        $jobs = JobPost::query()
            ->where('employer_profile_id', $employer->id)
            ->live()
            ->when($settings['hub'], fn ($q, $hub) => $q->where('hub', $hub))
            ->when($settings['category'], fn ($q, $cat) => $q->where('category', CategoryTaxonomy::nameFor($cat) ?? $cat))
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->limit((int) $settings['max_jobs'])
            ->get();

        $data = PublicJobPostResource::collection($jobs)->resolve($request);

        // The public page of a post lives under the slug of its listing, which
        // differs from the post's own slug when that one was already taken.
        $slugs = Job::query()->whereIn('job_post_id', $jobs->pluck('id'))->pluck('slug', 'job_post_id');
        $data = array_map(fn (array $post) => $post + [
            'page_url' => SiteUrl::job((string) ($slugs[$post['id']] ?? $post['slug'])),
        ], $data);

        $meta = [
            'company' => [
                'name' => $employer->company_name,
                'slug' => $employer->slug,
                'logo_path' => $employer->logo_path,
                'website' => $employer->website,
                'is_verified' => $employer->isVerified(),
            ],
            'count' => $jobs->count(),
            'branding' => (bool) $settings['branding'],
        ];

        // Free tier shows a "Powered by" backlink → SEO fuel (§5.1).
        if ($settings['branding']) {
            $meta['powered_by'] = [
                'label' => 'Powered by Zimbabwe Jobs',
                'url' => SiteUrl::home(),
            ];
        }

        // Weak-ish strong ETag over the payload + the newest row timestamp so
        // any edit/publish/expiry busts the cache.
        $fingerprint = md5(json_encode([$data, $meta, optional($jobs->max('updated_at'))?->timestamp]));
        $etag = '"'.$fingerprint.'"';

        if (trim($request->headers->get('If-None-Match', '')) === $etag) {
            return response('', 304)->withHeaders($this->cacheHeaders($etag));
        }

        return ApiResponse::success($data, $meta)->withHeaders($this->cacheHeaders($etag));
    }

    /** @return array<string, string> */
    private function cacheHeaders(string $etag): array
    {
        return [
            'Cache-Control' => 'public, max-age='.self::CACHE_SECONDS,
            'ETag' => $etag,
        ];
    }
}
