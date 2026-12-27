<?php

namespace App\Domains\Jobs\Mail;

use App\Domains\Jobs\Models\Job;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * The forward of new Technology listings to the alert inboxes
 * (`jobs:send-it-alerts`), in the site's email layout: each job with its
 * closing date and how to apply.
 */
class ItJobsDigest extends Mailable
{
    /** @param  Collection<int, Job>  $jobs */
    public function __construct(public Collection $jobs) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->jobs->count() === 1
            ? 'New tech job: '.$this->jobs->first()->title
            : $this->jobs->count().' new tech jobs');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.it-jobs',
            text: 'emails.text.it-jobs',
            with: ['preheader' => $this->jobs->take(3)->pluck('title')->implode(', ')],
        );
    }
}
