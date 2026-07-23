<?php

namespace App\Domains\Monetization\Services;

use App\Domains\Employer\Enums\UnlockStatus;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Enums\ContactAccessStatus;
use App\Domains\Monetization\Enums\CreditReason;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Domains\Monetization\Models\ContactAccessPurchase;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Monetization\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Stream D — turns a CONFIRMED payment into the thing it bought (Module 10).
 *
 * This is the payoff of the manual payment-confirmation workflow: an admin flips
 * a payment to `confirmed`, and this service performs the matching side effect —
 * granting credits, activating a featured placement, unlocking contact access,
 * or flipping white-label branding. Cross-stream effects are applied through the
 * OWNER's Eloquent model (JobPost, EmployerProfile, …), never by altering their
 * tables (docs/BACKEND_PLAN.md §3).
 */
class PaymentFulfillment
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /**
     * Fulfil a freshly-confirmed payment. Idempotency is the caller's job (only
     * call on the pending → confirmed transition).
     */
    public function fulfil(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            match ($payment->purpose) {
                PaymentPurpose::CreditTopup => $this->grantCredits($payment),
                PaymentPurpose::FeaturedPlacement => $this->activateFeatured($payment),
                PaymentPurpose::ContactAccess => $this->activateContactAccess($payment),
                PaymentPurpose::WhiteLabel => $this->enableWhiteLabel($payment),
                // premium_template, paid_posting, cv_writing, ad_placement carry
                // no automatic side effect — the confirmed payment IS the record
                // of entitlement / order. Nothing further to do here.
                default => null,
            };
        });
    }

    private function grantCredits(Payment $payment): void
    {
        $credits = (int) ($payment->metadata['credits'] ?? 0);

        if ($credits <= 0) {
            return; // nothing to grant; admin can correct via an admin grant
        }

        $this->ledger->grant(
            $payment->user,
            $credits,
            CreditReason::Purchase,
            "Credit top-up from payment #{$payment->id}",
            'payment',
            $payment->id,
        );
    }

    private function activateFeatured(Payment $payment): void
    {
        $meta = $payment->metadata ?? [];
        $type = ($meta['placement_type'] ?? PlacementType::Featured->value) === PlacementType::Sponsored->value
            ? PlacementType::Sponsored
            : PlacementType::Featured;

        $days = $type === PlacementType::Sponsored
            ? config('monetization.durations.sponsored_days')
            : config('monetization.durations.featured_days');

        FeaturedPlacement::create([
            'placement_type' => $type->value,
            'placeable_type' => $payment->payable_type ?? ($meta['placeable_type'] ?? 'job_post'),
            'placeable_id' => $payment->payable_id ?? ($meta['placeable_id'] ?? 0),
            'user_id' => $payment->user_id,
            'payment_id' => $payment->id,
            'hub' => $meta['hub'] ?? null,
            'priority' => (int) ($meta['priority'] ?? 0),
            'status' => PlacementStatus::Active->value,
            'starts_at' => now(),
            'ends_at' => now()->addDays($days),
        ]);

        $this->markJobFeatured($payment->payable_type ?? ($meta['placeable_type'] ?? null), $payment->payable_id ?? ($meta['placeable_id'] ?? null));
    }

    private function activateContactAccess(Payment $payment): void
    {
        $purchase = ContactAccessPurchase::where('payment_id', $payment->id)->first();

        if ($purchase === null) {
            return;
        }

        // Re-verify consent at fulfilment time: the candidate must still have an
        // accepted Stream C unlock request. Payment alone never reveals contact.
        if (! $this->hasConsent($purchase->user_id, $purchase->candidate_user_id)) {
            return; // stays pending until consent is granted; admin can refund
        }

        $purchase->update([
            'status' => ContactAccessStatus::Active->value,
            'activated_at' => now(),
            'expires_at' => now()->addDays(config('monetization.durations.contact_access_days')),
        ]);
    }

    private function enableWhiteLabel(Payment $payment): void
    {
        $profile = EmployerProfile::where('user_id', $payment->user_id)->first();

        if ($profile === null) {
            return;
        }

        // Flip the §5.1 embed branding flag off (white-label). Stream D owns this
        // flag by design — see EmployerProfile::resolvedEmbedSettings().
        $settings = $profile->resolvedEmbedSettings();
        $settings['branding'] = false;
        $profile->update(['embed_settings' => $settings]);
    }

    /** True when the employer holds an accepted Stream C contact-unlock for the candidate. */
    private function hasConsent(int $employerUserId, int $candidateUserId): bool
    {
        return ContactUnlockRequest::query()
            ->whereHas('employerProfile', fn ($q) => $q->where('user_id', $employerUserId))
            ->where('candidate_user_id', $candidateUserId)
            ->where('status', UnlockStatus::Accepted->value)
            ->exists();
    }

    /** Flip a Stream C direct post's is_featured badge (row write via owner model). */
    private function markJobFeatured(?string $type, ?int $id): void
    {
        if ($type !== 'job_post' || $id === null) {
            return; // aggregated job_listings are boosted purely via the placement query
        }

        JobPost::whereKey($id)->update(['is_featured' => true]);
    }
}
