<?php

namespace App\Domains\Shared\Support;

use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Collection;

/** What happened when one subscriber's job alert was attempted (JobAlertSender::send). */
final class AlertOutcome
{
    /** The message went out. */
    public const SENT = 'sent';

    /** No new job matches the subscriber: nothing was sent and they stay due. */
    public const NO_MATCH = 'no_match';

    /** The mail server or the WhatsApp API refused it. */
    public const FAILED = 'failed';

    /** A WhatsApp subscriber while WhatsApp is not connected: kept on the list. */
    public const WAITING = 'waiting';

    /** @var Collection<int, Job> */
    public readonly Collection $jobs;

    /** @param  Collection<int, Job>|null  $jobs  the jobs the message lists */
    public function __construct(
        public readonly string $status,
        ?Collection $jobs = null,
        public readonly int $total = 0,
        public readonly ?string $error = null,
    ) {
        $this->jobs = $jobs ?? new Collection;
    }

    public function sent(): bool
    {
        return $this->status === self::SENT;
    }
}
