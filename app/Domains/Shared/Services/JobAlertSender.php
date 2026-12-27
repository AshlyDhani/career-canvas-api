<?php

namespace App\Domains\Shared\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Mail\JobAlertDigest;
use App\Domains\Shared\Mail\SubscriptionConfirmed;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Support\AlertOutcome;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one subscriber their job alert, by email or WhatsApp, and writes the
 * send log. The scheduled command, the "Send now" buttons in the panel and the
 * previews all go through here, so they can never disagree about what a
 * subscriber is sent.
 *
 * A message covers what was published since the subscriber's last one (the
 * last few days for someone never messaged, and never further back than that,
 * so a long quiet spell does not turn into a wall of old jobs).
 */
class JobAlertSender
{
    public function __construct(
        private readonly JobAlertMatcher $matcher,
        private readonly WhatsAppSender $whatsapp,
        private readonly AlertSettings $settings,
    ) {}

    /**
     * What the subscriber's next message would hold.
     *
     * @return array{jobs: Collection<int, Job>, total: int, url: string, since: CarbonInterface}
     */
    public function compose(Subscriber $subscriber, ?int $limit = null, ?int $days = null): array
    {
        $limit = max(1, $limit ?? $this->settings->maxJobs());
        $floor = now()->subDays(max(1, $days ?? $this->settings->lookbackDays()));
        $since = $subscriber->last_sent_at?->greaterThan($floor) ? $subscriber->last_sent_at : $floor;

        $query = $this->matcher->query($subscriber, $since);
        $total = (clone $query)->count();

        return [
            'jobs' => $total === 0 ? new Collection : $query->limit($limit)->get(),
            'total' => $total,
            'url' => $this->matcher->listingUrl($subscriber),
            'since' => $since,
        ];
    }

    /** @param  Collection<int, Job>  $jobs */
    public function digest(Subscriber $subscriber, Collection $jobs, int $total): JobAlertDigest
    {
        return new JobAlertDigest($subscriber, $jobs, $total, $this->matcher->listingUrl($subscriber), $this->matcher->headline($subscriber));
    }

    /**
     * Send the subscriber what is new for them, and record it. Nothing is sent
     * (and nothing recorded) when no job matches: they stay due, so the next
     * matching job reaches them on the following run.
     */
    public function send(Subscriber $subscriber, ?int $limit = null, ?int $days = null): AlertOutcome
    {
        if ($subscriber->channel === Subscriber::WHATSAPP && ! $this->whatsapp->configured()) {
            return new AlertOutcome(AlertOutcome::WAITING);
        }

        $alert = $this->compose($subscriber, $limit, $days);

        if ($alert['total'] === 0) {
            return new AlertOutcome(AlertOutcome::NO_MATCH);
        }

        $subject = null;

        try {
            if ($subscriber->channel === Subscriber::WHATSAPP) {
                $this->whatsapp->sendJobAlert($subscriber, $alert['jobs'], $alert['total'], $alert['url']);
            } else {
                $mail = $this->digest($subscriber, $alert['jobs'], $alert['total']);
                $subject = $mail->envelope()->subject;
                Mail::to($subscriber->contact)->send($mail);
            }
        } catch (Throwable $e) {
            Log::warning("Job alert to subscriber {$subscriber->id} failed: {$e->getMessage()}");
            $this->record($subscriber, SubscriberDelivery::DIGEST, SubscriberDelivery::FAILED, $subject, $alert['jobs']->count(), $alert['total'], $e->getMessage());

            return new AlertOutcome(AlertOutcome::FAILED, $alert['jobs'], $alert['total'], $e->getMessage());
        }

        $subscriber->forceFill(['last_sent_at' => now()])->save();
        $this->record($subscriber, SubscriberDelivery::DIGEST, SubscriberDelivery::SENT, $subject, $alert['jobs']->count(), $alert['total']);

        return new AlertOutcome(AlertOutcome::SENT, $alert['jobs'], $alert['total']);
    }

    /**
     * The newsletter as this subscriber would see it, for looking at: their
     * matches of the last few days, or (so there is always something to look
     * at) their newest matches of any age, or simply the newest jobs.
     */
    public function preview(Subscriber $subscriber): JobAlertDigest
    {
        $limit = $this->settings->maxJobs();
        $recent = $this->matcher->query($subscriber, now()->subDays($this->settings->lookbackDays()));
        $total = (clone $recent)->count();
        $jobs = $total > 0 ? $recent->limit($limit)->get() : $this->matcher->query($subscriber)->limit($limit)->get();

        if ($jobs->isEmpty()) {
            $jobs = Job::query()->published()->with(['company', 'category', 'location', 'hub'])
                ->orderByDesc('published_at')->orderByDesc('id')->limit($limit)->get();
        }

        return $this->digest($subscriber, $jobs, max($total, $jobs->count()));
    }

    /** The confirmation mail as this subscriber would see it. */
    public function welcomePreview(Subscriber $subscriber, bool $updated = false): SubscriptionConfirmed
    {
        return new SubscriptionConfirmed(
            $subscriber,
            $this->matcher->summary($subscriber),
            $this->matcher->query($subscriber)->count(),
            $this->matcher->listingUrl($subscriber),
            $updated,
        );
    }

    /**
     * A stand-in subscriber for previews and test sends: the same choices as
     * $like (or none), but never a real token, so the links in a test mail
     * cannot change or stop anybody's alert.
     */
    public function sample(?Subscriber $like = null, string $contact = 'you@example.com'): Subscriber
    {
        return new Subscriber([
            'channel' => Subscriber::EMAIL,
            'contact' => $contact,
            'topic' => Subscriber::TOPIC_JOBS,
            'token' => 'preview',
            'hubs' => $like?->hubs,
            'categories' => $like?->categories,
            'locations' => $like?->locations,
            'frequency' => $like?->frequency ?? Subscriber::WEEKLY,
        ]);
    }

    /**
     * Mail a test copy of the newsletter to $address. Not recorded, and the
     * recipient is not added to any list.
     *
     * @throws Throwable when the mail server refuses it
     */
    public function sendTest(string $address, ?Subscriber $like = null): void
    {
        $mail = $this->preview($this->sample($like, $address));
        $mail->testCopy = true;

        Mail::to($address)->send($mail);
    }

    /** Write one line of the send log. Never lets the log stop a send. */
    public function record(Subscriber $subscriber, string $kind, string $status, ?string $subject = null, int $jobs = 0, int $matched = 0, ?string $error = null): void
    {
        if (! $subscriber->exists) {
            return;
        }

        try {
            SubscriberDelivery::create([
                'subscriber_id' => $subscriber->id,
                'channel' => $subscriber->channel,
                'kind' => $kind,
                'status' => $status,
                'subject' => $subject !== null ? Str::limit($subject, 250, '') : null,
                'jobs_count' => $jobs,
                'matched_count' => $matched,
                'error' => $error !== null ? Str::limit($error, 1000) : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Drop log lines older than the retention in config/newsletter.php. */
    public function pruneLog(): int
    {
        $days = max(7, (int) config('newsletter.log_days', 180));

        try {
            return SubscriberDelivery::query()->where('created_at', '<', now()->subDays($days))->delete();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
