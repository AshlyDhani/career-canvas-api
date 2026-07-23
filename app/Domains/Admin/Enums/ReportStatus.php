<?php

namespace App\Domains\Admin\Enums;

/** Stream D — state of a job report (Module 13). */
enum ReportStatus: string
{
    case Pending = 'pending';
    case Reviewed = 'reviewed';
    case Actioned = 'actioned';   // job pulled / employer warned
    case Dismissed = 'dismissed'; // no action needed

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
