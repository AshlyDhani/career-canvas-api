<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Models\EmployerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells an employer what we decided about the listed company they said is theirs. */
class CompanyClaimDecided extends Notification
{
    use Queueable;

    public function __construct(public EmployerProfile $profile, public string $company, public bool $approved) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Hello '.($notifiable->name ?? 'there').',');

        if ($this->approved) {
            return $mail
                ->subject("{$this->company} is now linked to your account")
                ->line("We have confirmed that you recruit for {$this->company}.")
                ->line('Jobs you post from now on appear on the company\'s page, next to the adverts already listed there.')
                ->action('Open your dashboard', url('/recruit'));
        }

        return $mail
            ->subject("We could not link {$this->company} to your account")
            ->line("We could not confirm that you recruit for {$this->company}, so your account was not linked to its page.")
            ->line('You can still post jobs: they appear under your own company page.')
            ->line('If this is a mistake, reply to this email or ask again with an email address at the company\'s own domain.')
            ->action('Open your company profile', url('/recruit/company-profile'));
    }
}
