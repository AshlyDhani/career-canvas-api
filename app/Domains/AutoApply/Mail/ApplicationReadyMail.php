<?php

namespace App\Domains\AutoApply\Mail;

use App\Domains\AutoApply\Http\Controllers\ReviewController;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * To the job seeker: an application has been written and is waiting for them.
 * The two PDFs are attached so they can be read anywhere; the link opens the
 * page where it is sent (a button there, never the link itself, sends it).
 */
class ApplicationReadyMail extends Mailable
{
    public function __construct(public AutoApplication $application, public AutoApplyProfile $profile) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Ready to send: your application for '.$this->application->job_title);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.application-ready',
            text: 'emails.text.application-ready',
            with: [
                'reviewUrl' => ReviewController::link($this->application),
                'preheader' => 'Read it, then send it with one button. Nothing has gone to the employer yet.',
            ],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        if (! $this->application->hasDocuments()) {
            return [];
        }

        return [
            Attachment::fromStorageDisk(AutoApplyProfile::DISK, $this->application->cover_path)->as('Cover Letter.pdf')->withMime('application/pdf'),
            Attachment::fromStorageDisk(AutoApplyProfile::DISK, $this->application->cv_path)->as('CV.pdf')->withMime('application/pdf'),
        ];
    }
}
