<?php

namespace App\Domains\Employer\Notifications;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Services\CompanyClaims;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the work email an employer gave when they said a listed company is
 * theirs. Opening the link shows the address is real and is theirs.
 */
class ConfirmCompanyClaim extends Notification
{
    use Queueable;

    public function __construct(public EmployerProfile $profile) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $company = $this->profile->claimedCompany?->name ?? $this->profile->company_name;
        $site = config('seo.site.name', config('app.name'));
        $days = CompanyClaims::linkDays();

        return (new MailMessage)
            ->subject("Confirm that you work at {$company}")
            ->greeting('Hello,')
            ->line("Someone with an employer account on {$site} said they recruit for {$company}, and gave this address as their work email.")
            ->line('If that was you, confirm the address so your jobs can appear on the company\'s page.')
            ->action('Confirm my work email', app(CompanyClaims::class)->confirmationUrl($this->profile))
            ->line("The link works for {$days} days.")
            ->line('If this was not you, ignore this email and nothing will change.');
    }
}
