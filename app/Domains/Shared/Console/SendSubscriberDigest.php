<?php

namespace App\Domains\Shared\Console;

use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Services\AlertSettings;
use App\Domains\Shared\Services\JobAlertMatcher;
use App\Domains\Shared\Services\JobAlertSender;
use App\Domains\Shared\Services\NewsletterRun;
use App\Domains\Shared\Services\WhatsAppSender;
use App\Domains\Shared\Support\AlertOutcome;
use Illuminate\Console\Command;

/**
 * The job-alert newsletter: sends each subscriber the new jobs that match
 * THEIR preferences (hubs, categories, cities; see JobAlertMatcher), by email
 * or WhatsApp, and writes the send log.
 *
 * The schedule runs it every hour with --scheduled. In that mode it respects
 * what the admin set in the panel (People, Newsletter): it does nothing while
 * the newsletter is paused or outside the sending hours, and sends at most the
 * hourly cap, leaving the rest for the next run. Run by hand, without the
 * flag, it sends to everyone due straight away.
 *
 * A daily subscriber is due every day and a weekly one every seventh day; a
 * subscriber with nothing new to hear about is skipped and stays due, so the
 * next matching job reaches them on the following run.
 *
 * WhatsApp needs the Business Cloud API (WhatsAppSender). Until that is
 * configured, WhatsApp subscribers are kept and counted here, not messaged.
 */
class SendSubscriberDigest extends Command
{
    protected $signature = 'subscribers:send-digest
        {--days= : How far back to look for someone who has not been messaged before (default: the newsletter setting)}
        {--limit= : Most jobs to show in one message (default: the newsletter setting)}
        {--max= : Most messages to send in this run (default: no cap, or the hourly cap with --scheduled)}
        {--scheduled : Respect the pause switch, the sending hours and the hourly cap set in the panel}
        {--dry-run : Show who would get what, without sending or recording anything}';

    protected $description = 'Send job-alert subscribers the new jobs matching their preferences';

    public function handle(NewsletterRun $run, JobAlertSender $sender, JobAlertMatcher $matcher, WhatsAppSender $whatsapp, AlertSettings $settings): int
    {
        $dry = (bool) $this->option('dry-run');
        $days = $this->option('days') !== null ? max(1, (int) $this->option('days')) : null;
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $max = $this->option('max') !== null ? max(1, (int) $this->option('max')) : null;

        if ($this->option('scheduled')) {
            if (! $settings->enabled()) {
                $this->line('The newsletter is paused (People, Newsletter in the admin panel). Nothing sent.');

                return self::SUCCESS;
            }

            if (! $settings->inSendingHours()) {
                $this->line('Outside the sending hours ('.$settings->sendingHoursLabel().'). Nothing sent.');

                return self::SUCCESS;
            }

            $max ??= $settings->maxPerRun();
        }

        $counts = $dry
            ? $this->dryRun($sender, $matcher, $whatsapp, $limit, $days)
            : $run->send($max, $limit, $days, function (Subscriber $subscriber, AlertOutcome $outcome): void {
                if ($outcome->status === AlertOutcome::FAILED) {
                    $this->warn("Failed for subscriber {$subscriber->id}: {$outcome->error}");
                }
            });

        $this->info(sprintf(
            '%s: %d. Nothing new for: %d. Failed: %d.',
            $dry ? 'Would send' : 'Alerts sent',
            $counts['sent'],
            $counts['no_match'],
            $counts['failed'],
        ));

        if ($counts['capped'] ?? false) {
            $this->line("Stopped at the cap of {$max} for this run. The rest go out with the next run.");
        }

        if ($counts['whatsapp_waiting'] > 0) {
            $this->warn("WhatsApp is not configured: {$counts['whatsapp_waiting']} WhatsApp subscriber(s) are waiting (set WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_TEMPLATE).");
        }

        if (! $dry) {
            $sender->pruneLog();
        }

        return self::SUCCESS;
    }

    /**
     * Who would get what, one line each. Sends and records nothing.
     *
     * @return array{sent: int, no_match: int, failed: int, whatsapp_waiting: int}
     */
    private function dryRun(JobAlertSender $sender, JobAlertMatcher $matcher, WhatsAppSender $whatsapp, ?int $limit, ?int $days): array
    {
        $counts = ['sent' => 0, 'no_match' => 0, 'failed' => 0, 'whatsapp_waiting' => 0];

        Subscriber::query()->jobAlerts()->due()->eachById(function (Subscriber $subscriber) use ($sender, $matcher, $whatsapp, $limit, $days, &$counts) {
            if ($subscriber->channel === Subscriber::WHATSAPP && ! $whatsapp->configured()) {
                $counts['whatsapp_waiting']++;

                return;
            }

            $alert = $sender->compose($subscriber, $limit, $days);

            if ($alert['total'] === 0) {
                $counts['no_match']++;

                return;
            }

            $this->line(sprintf(
                '%s %s  [%s]  %d new, e.g. %s',
                str_pad($subscriber->channel, 8),
                $subscriber->maskedContact(),
                $matcher->headline($subscriber),
                $alert['total'],
                $alert['jobs']->take(2)->pluck('title')->implode(' | '),
            ));
            $counts['sent']++;
        });

        return $counts;
    }
}
