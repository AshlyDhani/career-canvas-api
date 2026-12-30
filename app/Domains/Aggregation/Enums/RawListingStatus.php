<?php

namespace App\Domains\Aggregation\Enums;

/** Staging status of a fetched item (`raw_listings.status`). */
enum RawListingStatus: string
{
    case Pending = 'pending';       // fetched, not yet promoted
    case Promoted = 'promoted';     // written into job_listings
    case Duplicate = 'duplicate';   // a copy of a listing already on the site (DuplicateListings)
    case Ignored = 'ignored';       // filtered out (missing required fields, etc.)
    case Purged = 'purged';         // its listing was deleted after the retention window
}
