<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Aggregation\Jobs\ScrapeSource;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use Illuminate\Console\Command;

/**
 * Dispatches the per-source scraper QUEUED job for every source that is due
 * (docs/AGGREGATION.md). Scheduled every 15 minutes; persistent workers do the
 * actual scraping off the `scrapers` queue.
 *
 *   php artisan aggregation:run                 # dispatch all due sources (queued)
 *   php artisan aggregation:run --source=vacancymail   # one source
 *   php artisan aggregation:run --force         # ignore the per-source frequency
 *   php artisan aggregation:run --sync --source=vacancymail  # run inline (debug/DoD)
 */
class RunAggregation extends Command
{
    protected $signature = 'aggregation:run
        {--source= : Limit to a single source slug}
        {--force : Ignore each source\'s fetch frequency (scrape now)}
        {--sync : Run inline instead of dispatching to the queue}';

    protected $description = 'Dispatch per-source scraper jobs for due aggregation sources';

    public function handle(SourceIngestor $ingestor): int
    {
        $query = Source::query()->crawlable();

        if ($slug = $this->option('source')) {
            $query->where('slug', $slug);
        }

        $sources = $query->get()->filter(
            fn (Source $s) => $this->option('force') || $s->isDue(),
        );

        if ($sources->isEmpty()) {
            $this->info('No sources are due.');

            return self::SUCCESS;
        }

        foreach ($sources as $source) {
            if ($this->option('sync')) {
                $run = $ingestor->run($source);
                $this->line("• {$source->name}: {$run->listings_created} new, {$run->listings_updated} updated, {$run->listings_duplicated} dup");
            } else {
                ScrapeSource::dispatch($source->id);
                $this->line("• queued {$source->name}");
            }
        }

        $this->info("Processed {$sources->count()} source(s).");

        return self::SUCCESS;
    }
}
