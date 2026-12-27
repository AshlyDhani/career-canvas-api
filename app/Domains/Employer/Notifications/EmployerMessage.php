<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A message an employer writes to one of their applicants from the workspace. */
class EmployerMessage extends Notification
{
    use Queueable;

    public function __construct(public Application $application, public string $subject, public string $body) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $post = $this->application->jobPost;
        $profile = $post?->employerProfile;
        $company = $profile?->company_name ?? 'The employer';

        $mail = (new MailMessage)
            ->subject($this->subject)
            ->greeting('Hello '.($this->application->applicant_name ?: 'there').',');

        foreach (preg_split('/\R{2,}/', trim($this->body)) ?: [] as $paragraph) {
            $mail->line(trim($paragraph));
        }

        $mail->line("Sent by {$company} about your application for ".($post?->title ?? 'their vacancy').'.');

        $replyTo = $profile?->contact_email ?: $profile?->user?->email;
        if (filled($replyTo)) {
            $mail->replyTo($replyTo, $company);
        }

        return $mail;
    }
}
