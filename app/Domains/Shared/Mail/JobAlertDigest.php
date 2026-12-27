<?php

namespace App\Domains\Shared\Mail;

use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Models\Subscriber;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The job alert: the newest jobs matching one subscriber's preferences.
 *
 * Carries List-Unsubscribe headers so the mail client's own "unsubscribe"
 * button works (one click, a POST), which is also what the large mailbox
 * providers require of bulk senders.
 */
class JobAlertDigest extends Mailable
{
    /** A copy an admin sent to look at: marked as a test in the subject and the body. */
    public bool $testCopy = false;

    /**
     * @param  Collection<int, Job>  $jobs  the jobs shown, newest first
     * @param  int  $total  every job that matches, which may be more than shown
     * @param  string  $headline  the alert in a few words ("Technology · Harare")
     */
    public function __construct(
        public Subscriber $subscriber,
        public Collection $jobs,
        public int $total,
        public string $listingUrl,
        public string $headline,
    ) {}

    public function envelope(): Envelope
    {
        $first = Str::limit((string) $this->jobs->first()?->title, 60);

        return new Envelope(subject: ($this->testCopy ? '[Test] ' : '').($this->total === 1
            ? 'New job for you: '.$first
            : $this->total.' new jobs for you, including '.$first));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.job-digest',
            text: 'emails.text.job-digest',
            with: ['preheader' => $this->preheader()],
        );
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->subscriber->oneClickUnsubscribeUrl().'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    /** The inbox preview line: the first few titles. */
    private function preheader(): string
    {
        return $this->jobs->take(3)->pluck('title')->implode(', ').($this->total > 3 ? ' and more.' : '.');
    }
}
