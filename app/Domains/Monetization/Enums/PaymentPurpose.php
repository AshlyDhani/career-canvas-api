<?php

namespace App\Domains\Monetization\Enums;

/**
 * Stream D — what a payment buys. Confirmation routes the payment to the matching
 * fulfilment in App\Domains\Monetization\Services\PaymentFulfillment.
 */
enum PaymentPurpose: string
{
    case CreditTopup = 'credit_topup';          // buy employer credits
    case FeaturedPlacement = 'featured_placement'; // feature/sponsor a job
    case ContactAccess = 'contact_access';       // unlock a consenting candidate's contact
    case PremiumTemplate = 'premium_template';   // unlock a paid CV template
    case PaidPosting = 'paid_posting';           // a paid direct job posting
    case CvWriting = 'cv_writing';               // CV-writing service order
    case WhiteLabel = 'white_label';             // remove embed "Powered by" branding (§5.1)
    case AdPlacement = 'ad_placement';           // buy a self-served banner slot

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
