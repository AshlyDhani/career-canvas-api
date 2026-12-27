<?php

namespace App\Domains\Social\Flyers\Http;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /flyers/{slug}.png?template=...
 *
 * The flyer for a live job, made on first request and served from disk after
 * that. A job with its own flyer gets that file (whatever its image type);
 * unknown, unpublished and closed jobs are a 404.
 */
final class FlyerController
{
    private const MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __invoke(Request $request, string $slug, MakesFlyers $flyers): Response
    {
        $job = Job::query()->published()->where('slug', $slug)->first();

        abort_if($job === null, 404);

        $template = $request->query('template');

        abort_if($template !== null && ! in_array($template, MakesFlyers::TEMPLATES, true), 404);

        $flyer = $flyers->for($job, $template);
        $disk = Storage::disk((string) config('social.flyers.disk', 'public'));

        abort_unless($disk->exists($flyer->path), 404);

        $response = response('', 200, [
            'Content-Type' => self::MIME[strtolower(pathinfo($flyer->path, PATHINFO_EXTENSION))] ?? 'image/png',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // The file name changes whenever the flyer does, so it makes a good validator.
        $response->setEtag(sha1($flyer->path));
        $response->setPublic();
        $response->setMaxAge(7 * 24 * 60 * 60);

        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response->setContent((string) $disk->get($flyer->path));
    }
}
