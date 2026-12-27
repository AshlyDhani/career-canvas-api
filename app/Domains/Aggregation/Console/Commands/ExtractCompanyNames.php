<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Aggregation\Support\CompanyNameExtractor;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Fills in the employer for already-ingested listings that have none, when the
 * posting's own text names it. New listings get this at ingest time.
 */
class ExtractCompanyNames extends Command
{
    protected $signature = 'aggregation:extract-companies {--dry-run}';

    protected $description = 'Read employer names out of descriptions for listings that have no company';

    public function handle(): int
    {
        $done = 0;

        Job::query()->whereNull('company_id')->whereNull('job_post_id')->with('hub')->each(function (Job $job) use (&$done) {
            $name = CompanyNameExtractor::extract($job->title, $job->description, $job->hub?->slug, $job->source_name);

            if ($name === null) {
                return;
            }

            $this->line("#{$job->id} {$job->title}  =>  {$name}");

            if (! $this->option('dry-run')) {
                $company = Company::findBySlugOrAlias(Str::slug($name)) ?? Company::firstOrCreate(
                    ['slug' => Str::slug($name)],
                    ['name' => $name, 'logo' => Str::upper(Str::substr($name, 0, 2))],
                );
                $job->forceFill(['company_id' => $company->id])->save();
                $job->refreshSearchDocument();
            }

            $done++;
        });

        $this->info(($this->option('dry-run') ? 'Would update ' : 'Updated ')."{$done} listing(s).");

        return self::SUCCESS;
    }
}
