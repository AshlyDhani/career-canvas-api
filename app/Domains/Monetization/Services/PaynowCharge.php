<?php

namespace App\Domains\Monetization\Services;

/** What the gateway needs to charge for anything: a CV order, a job boost, ... */
final class PaynowCharge
{
    public function __construct(
        public readonly string $reference,   // our order reference, e.g. CV-12 / BOOST-7
        public readonly int $amount,         // minor units
        public readonly string $currency,
        public readonly string $email,
        public readonly string $info,        // shown to the payer on Paynow
        public readonly string $resultUrl,   // server-to-server callback
        public readonly string $returnUrl,   // where the payer lands afterwards
        public readonly ?string $pollUrl = null,
    ) {}
}
