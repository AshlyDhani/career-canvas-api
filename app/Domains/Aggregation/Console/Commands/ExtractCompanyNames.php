<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Admin\Services\PageCache;
use App\Domains\Aggregation\Services\KnownEmployers;
use App\Domains\Aggregation\Support\CompanyNameExtractor;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Fills in the employer for already-ingested listings that have none, when the
 * posting's own text names it or is headed by a company already on the site
 * (KnownEmployers). New listings get this at ingest time; this runs every hour
 * for the ones that came in before their employer was listed.
 */
class ExtractCompanyNames extends Command
{
    protected $signature = 'aggregation:extract-companies {--dry-run}';

    protected $description = 'Read employer names out of descriptions for listings that have no company';

    public function handle(KnownEmployers $employers, PageCache $pages): int
    {
        $done = 0;
        $dryRun = (bool) $this->option('dry-run');
        $employers->forget();

        Job::query()->whereNull('company_id')->whereNull('job_post_id')->with('hub')->eachById(function (Job $job) use (&$done, $employers, $dryRun) {
            $name = CompanyNameExtractor::extract($job->title, $job->description, $job->hub?->slug, $job->source_name);
            $company = $name === null ? $employers->heading($job->description, $job->source_name) : null;

            if ($name === null && $company === null) {
                return;
            }

            $this->line("#{$job->id} {$job->title}  =>  ".($name ?? $company->name.' (heads the advert)'));

            if (! $dryRun) {
                $company ??= Company::findByName($name) ?? Company::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name, 'logo' => Str::upper(Str::substr($name, 0, 2))],
                );
                $job->forceFill(['company_id' => $company->id])->save();
                $job->refreshSearchDocument();
            }

            $done++;
        });

        if (! $dryRun && $done > 0) {
            $pages->flush();
        }

        $this->info(($dryRun ? 'Would update ' : 'Updated ')."{$done} listing(s).");

        return self::SUCCESS;
    }
}
