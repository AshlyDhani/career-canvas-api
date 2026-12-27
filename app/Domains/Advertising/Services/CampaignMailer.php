<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The emails around a booking: plain text, one per step. A mail outage never
 * undoes or hides the step itself, so every send is caught and logged.
 */
class CampaignMailer
{
    public function __construct(private readonly MediaKit $kit) {}

    /** A booking was made. The office always hears; the client hears when they chose to pay by transfer. */
    public function booked(AdCampaign $campaign): void
    {
        $this->office(
            "New advert booking {$campaign->reference()} ({$campaign->package_name})",
            "A new advert was booked.\n\n".$this->summary($campaign)
            ."\nPayment: ".AdCampaign::METHODS[$campaign->payment_method]." (".$campaign->payment_status.")"
            ."\n\nReview the artwork in the admin: ".SiteUrl::to('/admin/advert-bookings'),
        );

        if ($campaign->payment_method === AdCampaign::METHOD_TRANSFER) {
            $details = $this->kit->paymentDetails();

            $this->client($campaign, "Your advert booking {$campaign->reference()}",
                "Thank you for booking with ".$this->site().".\n\n".$this->summary($campaign)
                ."\n".($details
                    ? "To pay by bank transfer, use these details and quote {$campaign->reference()} as the reference:\n\n{$details}\n"
                    : "We will email you an invoice with our payment details shortly. Please quote {$campaign->reference()} when you pay.\n")
                ."\nYour advert goes live once payment is received and the artwork is approved."
                ."\n\nFollow your booking here: ".SiteUrl::to($campaign->statusPath()),
            );
        }
    }

    public function paid(AdCampaign $campaign): void
    {
        $this->client($campaign, "Payment received: advert {$campaign->reference()}",
            "We have received your payment of {$campaign->money()} for the {$campaign->package_name} advert ({$campaign->days} days)."
            ."\n\n".($campaign->isApproved()
                ? 'Your artwork is already approved, so your advert is going live now.'
                : 'We are checking your artwork now. That takes one working day at most, and we email you as soon as it is live.')
            ."\n\nSign in to see how it performs: ".SiteUrl::to('/advertiser'),
        );

        $this->office(
            "Paid advert {$campaign->reference()} ({$campaign->package_name})",
            "An advert booking was paid.\n\n".$this->summary($campaign)
            ."\nPaynow ref: ".($campaign->paynow_reference ?: 'n/a')
            .($campaign->isApproved() ? '' : "\n\nThe artwork is waiting for your review: ".SiteUrl::to('/admin/advert-bookings')),
        );
    }

    public function approved(AdCampaign $campaign): void
    {
        $zone = (string) config('advertising.timezone');

        $this->client($campaign, "Your advert {$campaign->reference()} is approved",
            $campaign->isPaid() && $campaign->starts_at !== null
                ? "Good news: your {$campaign->package_name} advert is approved."
                    ."\n\nIt runs from ".$campaign->starts_at->timezone($zone)->format('j F Y').' to '.$campaign->ends_at->timezone($zone)->format('j F Y').'.'
                    ."\n\nSign in to follow its impressions and clicks, and to download a report: ".SiteUrl::to('/advertiser')
                : "Your {$campaign->package_name} artwork is approved. Your advert goes live as soon as payment of {$campaign->money()} is received."
                    ."\n\nPay or check your booking here: ".SiteUrl::to($campaign->statusPath()),
        );
    }

    public function rejected(AdCampaign $campaign): void
    {
        $this->client($campaign, "Your advert {$campaign->reference()} needs a change",
            "We could not approve the artwork for your {$campaign->package_name} advert yet."
            ."\n\nWhat to change:\n".trim((string) $campaign->review_note)
            ."\n\nSign in and upload new artwork here: ".SiteUrl::to('/advertiser')
            ."\n\nYour booking and payment are kept, and the run only starts once the advert is live.",
        );
    }

    /** The client uploaded new artwork: it is back in the office's queue. */
    public function resubmitted(AdCampaign $campaign): void
    {
        $this->office(
            "New artwork for advert {$campaign->reference()}",
            "{$campaign->company} uploaded new artwork for their {$campaign->package_name} advert.\n\n".$this->summary($campaign)
            ."\nReview it in the admin: ".SiteUrl::to('/admin/advert-bookings'),
        );
    }

    public function ended(AdCampaign $campaign): void
    {
        $ctr = $campaign->ctr();

        $this->client($campaign, "Your advert {$campaign->reference()} has finished: the results",
            "Your {$campaign->package_name} advert has finished its {$campaign->days} day run."
            ."\n\nImpressions: ".number_format($campaign->views)
            ."\nClicks: ".number_format($campaign->clicks)
            ."\nClick rate: ".($ctr === null ? 'n/a' : $ctr.'%')
            ."\n\nDownload the full report, or book the next run: ".SiteUrl::to('/advertiser'),
        );
    }

    private function summary(AdCampaign $campaign): string
    {
        return "Booking: {$campaign->reference()}\n"
            ."Package: {$campaign->package_name}, {$campaign->days} days\n"
            ."Amount: {$campaign->money()}\n"
            ."Company: {$campaign->company}\n"
            ."Contact: {$campaign->contact_name}, {$campaign->email}".($campaign->phone ? ", {$campaign->phone}" : '')."\n"
            ."Links to: {$campaign->target_url}\n"
            .'Start: '.($campaign->requested_start ? $campaign->requested_start->format('j F Y') : 'as soon as it is approved')."\n";
    }

    private function client(AdCampaign $campaign, string $subject, string $body): void
    {
        $this->send($campaign->email, $subject, "Hi {$campaign->contact_name},\n\n{$body}\n\n".$this->site());
    }

    private function office(string $subject, string $body): void
    {
        $to = config('advertising.notify_email') ?: config('site.contact_email');

        if (filled($to)) {
            $this->send((string) $to, $subject, $body);
        }
    }

    private function send(string $to, string $subject, string $body): void
    {
        try {
            Mail::raw($body, fn ($message) => $message->to($to)->subject($subject));
        } catch (Throwable $e) {
            Log::error('Advert booking email failed', ['to' => $to, 'subject' => $subject, 'error' => $e->getMessage()]);
        }
    }

    private function site(): string
    {
        return (string) config('seo.site.name', config('app.name'));
    }
}
