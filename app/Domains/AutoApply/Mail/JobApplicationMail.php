<?php

namespace App\Domains\AutoApply\Mail;

use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\Candidate\Models\Document;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * The application itself, as an employer receives it: a plain personal email
 * (no site branding) with the cover letter, the CV and the person's chosen
 * documents attached. It leaves from the site's mailbox under the person's
 * name; a reply goes to the person, and so does a copy.
 */
class JobApplicationMail extends Mailable
{
    /** @param  Collection<int, Document>  $documents */
    public function __construct(
        public AutoApplication $application,
        public AutoApplyProfile $profile,
        public Collection $documents,
    ) {}

    public function envelope(): Envelope
    {
        $name = $this->profile->senderName();
        $own = $this->profile->replyAddress();

        return new Envelope(
            from: new Address((string) (config('auto_apply.from_address') ?: config('mail.from.address')), $name),
            replyTo: $own ? [new Address($own, $name)] : [],
            cc: $own ? [new Address($own, $name)] : [],
            subject: (string) $this->application->subject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.job-application',
            text: 'emails.text.job-application',
            with: ['body' => (string) $this->application->body],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        $name = self::fileName($this->profile->senderName());

        $files = [
            Attachment::fromStorageDisk(AutoApplyProfile::DISK, $this->application->cover_path)->as("{$name} - Cover Letter.pdf")->withMime('application/pdf'),
            Attachment::fromStorageDisk(AutoApplyProfile::DISK, $this->application->cv_path)->as("{$name} - CV.pdf")->withMime('application/pdf'),
        ];

        foreach ($this->documents as $document) {
            $files[] = Attachment::fromStorageDisk($document->disk, $document->path)
                ->as(self::fileName(pathinfo((string) $document->original_name, PATHINFO_FILENAME)).'.'.strtolower(pathinfo((string) $document->original_name, PATHINFO_EXTENSION) ?: 'pdf'))
                ->withMime($document->mime_type ?: 'application/octet-stream');
        }

        return $files;
    }

    /** A name safe to use for an attached file. */
    public static function fileName(string $name): string
    {
        return trim(preg_replace('/[^\p{L}\p{N} ._()-]+/u', ' ', $name) ?? '') ?: 'Document';
    }
}
