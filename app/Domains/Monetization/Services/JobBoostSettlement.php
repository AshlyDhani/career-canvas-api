<?php

namespace App\Domains\Monetization\Services;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Monetization\Models\JobBoost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Moves a JobBoost pending -> paid/failed from a Paynow-verified payload, exactly once, and activates the boost. */
class JobBoostSettlement
{
    public function __construct(private readonly PaynowGateway $paynow) {}

    public function refresh(JobBoost $boost): JobBoost
    {
        if ($boost->status !== JobBoost::PENDING || ! $boost->paynow_poll_url) {
            return $boost;
        }

        $post = JobPost::withTrashed()->find($boost->job_post_id);

        try {
            $data = $this->paynow->poll($boost->toCharge((string) $boost->user?->email, (string) $post?->title));
        } catch (Throwable $e) {
            report($e);

            return $boost;
        }

        return $data ? $this->apply($boost, $data) : $boost;
    }

    /** @param array<string, string> $data a payload whose hash is ALREADY verified */
    public function apply(JobBoost $boost, array $data): JobBoost
    {
        $status = (string) ($data['status'] ?? '');
        $justPaid = false;

        DB::transaction(function () use ($boost, $data, $status, &$justPaid) {
            $fresh = JobBoost::whereKey($boost->id)->lockForUpdate()->first();

            if ($fresh->status !== JobBoost::PENDING) {
                return;
            }

            if ($this->paynow->isPaid($status)) {
                $fresh->forceFill([
                    'status' => JobBoost::PAID,
                    'paid_at' => now(),
                    'paynow_reference' => $data['paynowreference'] ?? $fresh->paynow_reference,
                ])->save();
                $this->activate($fresh);
                $justPaid = true;
            } elseif ($this->paynow->isFailed($status)) {
                $fresh->forceFill(['status' => JobBoost::FAILED])->save();
            }
        });

        $boost->refresh();

        if ($justPaid) {
            $this->notify($boost);
        }

        return $boost;
    }

    private function activate(JobBoost $boost): void
    {
        $post = JobPost::find($boost->job_post_id);

        if ($post === null) {
            return; // post deleted while paying; the admin sees the paid boost and can refund
        }

        $days = (int) config($boost->tier === 'sponsored'
            ? 'monetization.durations.sponsored_days'
            : 'monetization.durations.featured_days');

        FeaturedPlacement::create([
            'placement_type' => $boost->tier,
            'placeable_type' => 'job_post',
            'placeable_id' => $post->id,
            'user_id' => $boost->user_id,
            'hub' => $post->hub,
            'priority' => $boost->tier === 'sponsored' ? 1 : 0,
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addDays($days),
        ]);

        // The JobPost observer carries is_featured through to the public listing.
        $post->update(['is_featured' => true]);
    }

    private function notify(JobBoost $boost): void
    {
        try {
            if ($admin = config('monetization.cv_order_notify_email')) {
                Mail::raw(
                    "Paid job boost BOOST-{$boost->id}\n\nTier: {$boost->tier}\nAmount: {$boost->currency} ".number_format($boost->amount / 100, 2)."\nJob post id: {$boost->job_post_id}\nPaynow ref: ".($boost->paynow_reference ?: 'n/a'),
                    fn ($m) => $m->to($admin)->subject("Paid job boost BOOST-{$boost->id}"),
                );
            }
        } catch (Throwable $e) {
            Log::error('Boost paid but notification failed', ['boost' => $boost->id, 'error' => $e->getMessage()]);
        }
    }
}
