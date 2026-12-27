<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to an applicant when an employer moves their application along the
 * hiring pipeline.
 */
class ApplicationStatusUpdated extends Notification
{
    use Queueable;

    public function __construct(public Application $application) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $job = $this->application->jobPost?->title ?? 'the role you applied for';
        $company = $this->application->jobPost?->employerProfile?->company_name ?? 'The employer';
        $status = $this->application->status;

        $message = (new MailMessage)
            ->subject('Update on your application: '.$job)
            ->greeting('Hello '.($this->application->applicant_name ?: 'there').',');

        return match ($status) {
            ApplicationStatus::Shortlisted => $message
                ->line("Good news: {$company} has shortlisted your application for {$job}.")
                ->line('They will contact you about the next step.'),
            ApplicationStatus::Interview => $message
                ->line("{$company} would like to interview you for {$job}.")
                ->line('They will send you the time and place.'),
            ApplicationStatus::Offer => $message
                ->line("Congratulations: {$company} is making you an offer for {$job}.")
                ->line('They will be in touch with the details.'),
            ApplicationStatus::Hired => $message
                ->line("Congratulations: {$company} has marked you as hired for {$job}."),
            ApplicationStatus::Rejected => $message
                ->line("Thank you for applying for {$job} at {$company}.")
                ->line('They have decided not to take your application further this time. We wish you well with your search.'),
            default => $message
                ->line("{$company} has updated your application for {$job}.")
                ->line('Status: '.$status->label().'.'),
        };
    }
}
