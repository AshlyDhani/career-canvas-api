<?php

namespace App\Domains\Shared\Mail;

use App\Domains\Shared\Models\Subscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Sent when someone subscribes to job alerts by email, or changes what they
 * receive: it plays their choices back and tells them how to change or stop
 * the alert. It is also how the owner of an address finds out, and can undo
 * it, if somebody else typed their email into the form.
 */
class SubscriptionConfirmed extends Mailable
{
    /**
     * @param  array{hubs: string, categories: string, locations: string, frequency: string}  $summary
     * @param  int  $matching  open jobs matching the alert right now
     * @param  bool  $updated  true when an existing alert was changed
     */
    public function __construct(
        public Subscriber $subscriber,
        public array $summary,
        public int $matching,
        public string $listingUrl,
        public bool $updated = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->updated
            ? 'Your job alert is updated'
            : 'You are subscribed to job alerts on '.config('seo.site.name'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.subscription-confirmed',
            text: 'emails.text.subscription-confirmed',
            with: ['preheader' => $this->summary['categories'].' · '.$this->summary['locations'].' · '.$this->summary['frequency']],
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->subscriber->oneClickUnsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }
}
