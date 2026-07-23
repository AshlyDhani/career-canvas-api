<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Models\ContactUnlockRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to a candidate when an employer requests to unlock their contact
 * details. The candidate must explicitly accept before anything is revealed —
 * this notification is the "candidate notified" half of the consent contract.
 */
class ContactUnlockRequested extends Notification
{
    use Queueable;

    public function __construct(public ContactUnlockRequest $unlockRequest) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = $this->unlockRequest->employerProfile->company_name ?? 'An employer';

        return (new MailMessage)
            ->subject('An employer wants to contact you')
            ->line("{$company} has requested access to your contact details on Zimbabwe Jobs.")
            ->line('Your details stay private until you accept.')
            ->line('Message: '.($this->unlockRequest->message ?: '—'));
    }
}
