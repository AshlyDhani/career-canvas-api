<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Models\ApplicationInterview;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The interview invitation an applicant gets when an employer books one. */
class InterviewScheduled extends Notification
{
    use Queueable;

    public function __construct(public ApplicationInterview $interview, public ?string $message = null) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $application = $this->interview->application;
        $post = $application?->jobPost;
        $profile = $post?->employerProfile;
        $job = $post?->title ?? 'the role you applied for';
        $company = $profile?->company_name ?? 'The employer';

        $mail = (new MailMessage)
            ->subject('Interview invitation: '.$job)
            ->greeting('Hello '.($application?->applicant_name ?: 'there').',')
            ->line("{$company} would like to interview you for {$job}.")
            ->line('When: '.$this->interview->scheduled_at->format('l j F Y, H:i').' ('.$this->interview->duration_minutes.' minutes)')
            ->line('How: '.$this->interview->modeLabel());

        if (filled($this->interview->location)) {
            $mail->line($this->interview->locationLabel().': '.$this->interview->location);
        }

        if (filled($this->message)) {
            $mail->line($this->message);
        }

        // Replies go to the employer, not to the site.
        $replyTo = $profile?->contact_email ?: $profile?->user?->email;
        if (filled($replyTo)) {
            $mail->replyTo($replyTo, $company)->line('Reply to this email if you cannot make it.');
        }

        return $mail;
    }
}
