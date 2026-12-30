<?php

namespace App\Domains\AutoApply\Enums;

/** Where an application written for a job seeker stands. */
enum ApplicationState: string
{
    /** Asked for by the person (written again): the next run writes it. */
    case Queued = 'queued';
    /** Written and waiting for the person to read and approve it. */
    case Review = 'review';
    case Sent = 'sent';
    /** The person chose not to send it. */
    case Skipped = 'skipped';
    /** The writer read the advert and judged it not a fit. */
    case NotRelevant = 'not_relevant';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Being written',
            self::Review => 'Waiting for you',
            self::Sent => 'Sent',
            self::Skipped => 'Skipped',
            self::NotRelevant => 'Not a fit',
            self::Failed => 'Could not be prepared',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'info',
            self::Review => 'warning',
            self::Sent => 'success',
            self::Failed => 'danger',
            default => 'gray',
        };
    }
}
