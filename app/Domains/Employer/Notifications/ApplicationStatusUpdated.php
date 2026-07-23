<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a candidate when an employer moves their application along the
 * inbox pipeline (reviewed / shortlisted / rejected / hired).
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
        return (new MailMessage)
            ->subject('Update on your application')
            ->line('The status of your application is now: '.$this->application->status->value.'.');
    }
}
