<?php

namespace App\Domains\Social\Flyers\Console;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Flyers\FlyerFactory;
use App\Domains\Social\Support\Flyer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan social:flyer {job} [--template=] [--all-templates]
 *
 * Writes the flyer for one job and prints where it is. Handy for checking a
 * design against a real listing before anything is posted.
 */
class FlyerCommand extends Command
{
    protected $signature = 'social:flyer
        {job : The job id or slug}
        {--template= : navy-bold, lime-split, clean-card, remote or cruise}
        {--all-templates : Draw every template for this job}';

    protected $description = 'Make the social media flyer for a job and print its path';

    public function handle(FlyerFactory $flyers): int
    {
        $key = (string) $this->argument('job');

        $job = Job::query()->where('slug', $key)->first()
            ?? (ctype_digit($key) ? Job::query()->find((int) $key) : null);

        if ($job === null) {
            $this->error("No job found for [$key].");

            return self::FAILURE;
        }

        $template = $this->option('template');

        if ($template !== null && ! in_array($template, MakesFlyers::TEMPLATES, true)) {
            $this->error("Unknown template [$template]. Use one of: ".implode(', ', MakesFlyers::TEMPLATES).'.');

            return self::FAILURE;
        }

        $this->line("Job #{$job->getKey()}: {$job->title}");

        $original = $flyers->original($job);

        if ($original !== null) {
            $this->info('This job has its own flyer. It is posted as it is, never one of the templates.');
            $this->report('original', $original);

            if (! $this->option('all-templates') && $template === null) {
                return self::SUCCESS;
            }

            $this->comment('Templates below are previews only.');
        }

        $templates = $this->option('all-templates') ? MakesFlyers::TEMPLATES : [$template ?? $flyers->templateFor($job)];

        foreach ($templates as $name) {
            $this->report($name, $flyers->generate($job, $name));
        }

        return self::SUCCESS;
    }

    private function report(string $label, Flyer $flyer): void
    {
        $disk = Storage::disk((string) config('social.flyers.disk', 'public'));

        $this->line(sprintf('  %-11s %s', $label, $disk->path($flyer->path)));
        $this->line(sprintf('  %-11s %s', '', $flyer->url));
    }
}
