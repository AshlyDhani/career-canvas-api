<?php

namespace App\Domains\Social\Flyers;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Support\Flyer;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Hands out the flyer for a job.
 *
 * A job that arrived with its own flyer (an employer's upload, or the picture
 * on the source listing) always gets that file back: it is copied byte for
 * byte to the public disk and never redrawn, resized or written over. Every
 * other job gets one of our templates, drawn once and kept until something the
 * flyer shows changes.
 *
 * Files live in one folder per job: social/flyers/{job id}/...
 */
class FlyerFactory implements MakesFlyers
{
    private const ORIGINAL_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(
        private readonly FlyerRenderer $renderer,
        private readonly RemoteImage $images,
        private readonly CompanyLogo $logos,
    ) {}

    public function for(Job $job, ?string $template = null): Flyer
    {
        return $this->original($job) ?? $this->generate($job, $template);
    }

    public function hasOriginal(Job $job): bool
    {
        return $this->original($job) !== null;
    }

    /**
     * The job's own flyer, copied untouched to the public disk; null when the
     * job has none or it is not a usable picture (a PDF, a dead link, a
     * thumbnail), in which case a template is used instead.
     */
    public function original(Job $job): ?Flyer
    {
        $url = $this->originalUrl($job);

        if ($url === null) {
            return null;
        }

        $disk = $this->disk();
        $stem = $this->folder($job).'/original-'.substr(sha1($url), 0, 12);

        foreach (['jpg', 'png', 'webp'] as $extension) {
            if ($disk->exists($stem.'.'.$extension)) {
                return $this->flyer($stem.'.'.$extension, true);
            }
        }

        $missKey = 'social:flyers:original-miss:'.sha1($url);

        if (Cache::has($missKey)) {
            return null;
        }

        $image = $this->images->fetch($url, (int) config('social.flyers.original.max_bytes', 8 * 1024 * 1024), self::ORIGINAL_TYPES);

        if ($image === null) {
            // Possibly a passing network fault: look again soon.
            Cache::put($missKey, true, now()->addMinutes(15));

            return null;
        }

        if ($image['width'] < (int) config('social.flyers.original.min_width', 400)
            || $image['height'] < (int) config('social.flyers.original.min_height', 400)) {
            Cache::put($missKey, true, now()->addHours(12));

            return null;
        }

        // A job keeps one original: drop the copy of a flyer it had before.
        foreach ($disk->files($this->folder($job)) as $file) {
            if (str_starts_with(basename($file), 'original-')) {
                $disk->delete($file);
            }
        }

        $path = $stem.'.'.$image['extension'];
        $disk->put($path, $image['bytes']);

        return $this->flyer($path, true);
    }

    /**
     * One of our templates for the job, whether or not it has its own flyer
     * (previews use this; posting goes through for()).
     */
    public function generate(Job $job, ?string $template = null): Flyer
    {
        $template ??= $this->templateFor($job);

        if (! in_array($template, self::TEMPLATES, true)) {
            throw new InvalidArgumentException("Unknown flyer template [$template].");
        }

        $job->loadMissing('company');
        $content = FlyerContent::fromJob($job, $this->logos->for($job->company));

        // The name changes with the job's last edit and with everything the
        // flyer shows, so a stale picture is never served.
        $stamp = substr(sha1(implode('|', [
            $content->fingerprint(),
            (string) $job->updated_at?->getTimestamp(),
            FlyerRenderer::VERSION,
            config('social.flyers.width'),
            config('social.flyers.height'),
        ])), 0, 12);

        $disk = $this->disk();
        $path = $this->folder($job).'/'.$template.'-'.$stamp.'.png';

        if (! $disk->exists($path)) {
            $bytes = $this->renderer->render($content, $template);

            foreach ($disk->files($this->folder($job)) as $file) {
                if (str_starts_with(basename($file), $template.'-')) {
                    $disk->delete($file);
                }
            }

            $disk->put($path, $bytes);
        }

        return $this->flyer($path, false, $template);
    }

    /** The template a job gets when none is asked for. */
    public function templateFor(Job $job): string
    {
        $job->loadMissing('hub');

        $rotation = array_values(array_intersect((array) config('social.flyers.rotation', []), self::TEMPLATES));

        return match ((string) $job->hub?->slug) {
            HubSlug::Remote->value => 'remote',
            HubSlug::CruiseShip->value => 'cruise',
            default => $rotation[0] ?? 'navy-bold',
        };
    }

    /** Delete every flyer file kept for a job (when the job is removed). */
    public function forget(Job $job): void
    {
        $this->disk()->deleteDirectory($this->folder($job));
    }

    /** The flyer link on the listing, or failing that on the employer's post behind it. */
    private function originalUrl(Job $job): ?string
    {
        $url = trim((string) $job->flyer_url);

        if ($url === '' && $job->job_post_id !== null) {
            $url = trim((string) $job->jobPost?->flyer_url);
        }

        return $url === '' ? null : $url;
    }

    private function flyer(string $path, bool $original, ?string $template = null): Flyer
    {
        $url = (string) $this->disk()->url($path);

        if (preg_match('#^https?://#i', $url) !== 1) {
            $url = url($url);
        }

        return new Flyer($path, $url, $original, $original ? null : $template);
    }

    private function folder(Job $job): string
    {
        return trim((string) config('social.flyers.directory', 'social/flyers'), '/').'/'.$job->getKey();
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('social.flyers.disk', 'public'));
    }
}
