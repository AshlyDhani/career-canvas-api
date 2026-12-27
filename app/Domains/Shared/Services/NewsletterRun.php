<?php

namespace App\Domains\Shared\Services;

use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Support\AlertOutcome;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * One pass over the subscribers whose next job alert is due: the body of the
 * scheduled command, and of the "Send due alerts now" button in the panel.
 *
 * A daily subscriber is due every day and a weekly one every seventh day. A
 * subscriber with nothing new to hear about is skipped and stays due. With a
 * cap, the pass stops after that many attempts and the rest wait for the next
 * pass, which is what spreads a long list over the hourly runs.
 */
class NewsletterRun
{
    /** Hours before a subscriber whose alert failed is tried again. */
    public const RETRY_AFTER_HOURS = 6;

    public function __construct(private readonly JobAlertSender $sender) {}

    /**
     * @param  int|null  $max  most messages to attempt (null: no cap)
     * @param  Closure(Subscriber, AlertOutcome): void|null  $each  called after every subscriber
     * @return array{sent: int, no_match: int, failed: int, whatsapp_waiting: int, capped: bool}
     */
    public function send(?int $max = null, ?int $limit = null, ?int $days = null, ?Closure $each = null): array
    {
        $counts = ['sent' => 0, 'no_match' => 0, 'failed' => 0, 'whatsapp_waiting' => 0, 'capped' => false];

        // By id, not by offset: a sent row leaves the "due" set while we page through it.
        $this->queue()->eachById(function (Subscriber $subscriber) use (&$counts, $max, $limit, $days, $each) {
            if ($max !== null && $max <= $counts['sent'] + $counts['failed']) {
                $counts['capped'] = true;

                return false;
            }

            $outcome = $this->sender->send($subscriber, $limit, $days);

            $counts[match ($outcome->status) {
                AlertOutcome::SENT => 'sent',
                AlertOutcome::FAILED => 'failed',
                AlertOutcome::WAITING => 'whatsapp_waiting',
                default => 'no_match',
            }]++;

            if ($each !== null) {
                $each($subscriber, $outcome);
            }

            return true;
        });

        return $counts;
    }

    /**
     * The subscribers a pass works through: everyone due, less those whose
     * last attempt failed in the past few hours. A dead address (or a mail
     * server having a bad hour) is then retried a few times a day, not on
     * every hourly run.
     *
     * @return Builder<Subscriber>
     */
    private function queue(): Builder
    {
        return Subscriber::query()->jobAlerts()->due()->whereDoesntHave('deliveries', function (Builder $failed): void {
            $failed->where('kind', SubscriberDelivery::DIGEST)
                ->where('status', SubscriberDelivery::FAILED)
                ->where('created_at', '>', now()->subHours(self::RETRY_AFTER_HOURS));
        });
    }

    /**
     * Who a pass would write to right now, without sending anything.
     *
     * @return array{due: int, email: int, whatsapp: int}
     */
    public function due(): array
    {
        $due = $this->queue();

        return [
            'due' => (clone $due)->count(),
            'email' => (clone $due)->where('channel', Subscriber::EMAIL)->count(),
            'whatsapp' => (clone $due)->where('channel', Subscriber::WHATSAPP)->count(),
        ];
    }
}
