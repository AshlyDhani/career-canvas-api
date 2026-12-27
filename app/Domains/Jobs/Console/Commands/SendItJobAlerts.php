<?php

namespace App\Domains\Jobs\Console\Commands;

use App\Domains\Jobs\Mail\ItJobsDigest;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails every open listing in the Technology category that has not been
 * forwarded yet to the inboxes in config('alerts.it_recipients'), with how to
 * apply and the closing date. One digest per run; each job is forwarded once
 * (`it_alert_sent_at`), so re-filing categories never re-sends a job.
 *
 * What counts as Technology is decided in one place: CategoryClassifier, when a
 * listing is ingested or re-filed.
 */
class SendItJobAlerts extends Command
{
    protected $signature = 'jobs:send-it-alerts {--dry-run : List what would be sent without sending}';

    protected $description = 'Forward new Technology-category jobs to the alert inboxes';

    public function handle(): int
    {
        $recipients = (array) config('alerts.it_recipients', []);

        if ($recipients === []) {
            $this->warn('No alert recipients configured; nothing to send.');

            return self::SUCCESS;
        }

        $jobs = Job::query()
            ->published()
            ->whereNull('it_alert_sent_at')
            ->whereHas('category', fn ($q) => $q->where('slug', CategoryTaxonomy::TECHNOLOGY))
            ->with(['company', 'category'])
            ->orderBy('id')
            ->get();

        if ($jobs->isEmpty()) {
            $this->info('No new Technology jobs.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $jobs->each(fn (Job $j) => $this->line("{$j->id}  {$j->title}"));

            return self::SUCCESS;
        }

        try {
            Mail::to($recipients)->send(new ItJobsDigest($jobs));
        } catch (Throwable $e) {
            Log::error('IT job alert failed to send: '.$e->getMessage());
            $this->error('Sending failed: '.$e->getMessage());

            return self::FAILURE;
        }

        Job::whereIn('id', $jobs->pluck('id'))->update(['it_alert_sent_at' => now()]);
        $this->info("Sent {$jobs->count()} job(s) to ".implode(', ', $recipients).'.');

        return self::SUCCESS;
    }
}
