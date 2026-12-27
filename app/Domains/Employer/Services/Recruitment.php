<?php

namespace App\Domains\Employer\Services;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\ApplicationInterview;
use App\Domains\Employer\Models\ApplicationNote;
use App\Domains\Employer\Notifications\ApplicationStatusUpdated;
use App\Domains\Employer\Notifications\EmployerMessage;
use App\Domains\Employer\Notifications\InterviewScheduled;
use App\Models\User;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * What an employer does to an application in the recruitment workspace: move
 * it along the pipeline, note it, book an interview, write to the applicant.
 *
 * Callers have already checked the application belongs to the employer.
 */
class Recruitment
{
    /**
     * Move an application to a stage. Returns false when it was already there.
     */
    public function move(Application $application, ApplicationStatus $to, bool $notify = false): bool
    {
        if ($application->status === $to) {
            return false;
        }

        $application->update(['status' => $to->value]);

        if ($notify) {
            $this->send($application, new ApplicationStatusUpdated($application));
        }

        return true;
    }

    public function note(Application $application, User $author, string $body): ApplicationNote
    {
        return $application->notes()->create([
            'author_user_id' => $author->id,
            'body' => trim($body),
        ]);
    }

    /**
     * Book an interview. An application still short of the interview stage is
     * moved to it.
     *
     * @param  array{scheduled_at: mixed, duration_minutes?: int|null, mode?: string|null, location?: string|null, notes?: string|null}  $data
     */
    public function scheduleInterview(Application $application, User $by, array $data, bool $notify = false, ?string $message = null): ApplicationInterview
    {
        $interview = $application->interviews()->create([
            'scheduled_at' => $data['scheduled_at'],
            'duration_minutes' => (int) ($data['duration_minutes'] ?? 45) ?: 45,
            'mode' => $data['mode'] ?? 'in_person',
            'location' => $data['location'] ?? null,
            'notes' => $data['notes'] ?? null,
            'outcome' => 'scheduled',
            'created_by_user_id' => $by->id,
        ]);

        if (in_array($application->status, [ApplicationStatus::New, ApplicationStatus::Reviewed, ApplicationStatus::Shortlisted], true)) {
            $application->update(['status' => ApplicationStatus::Interview->value]);
        }

        if ($notify) {
            $this->send($application, new InterviewScheduled($interview, $message));
        }

        return $interview;
    }

    /** Email the applicant. False when there is no address or the mail failed. */
    public function message(Application $application, string $subject, string $body): bool
    {
        return $this->send($application, new EmployerMessage($application, $subject, $body));
    }

    public function canEmail(Application $application): bool
    {
        return filled($this->emailFor($application));
    }

    /**
     * Deliver to the applicant: their account when they have one, otherwise
     * the address on the application. A mail failure never breaks the action
     * that triggered it.
     */
    private function send(Application $application, BaseNotification $notification): bool
    {
        $email = $this->emailFor($application);

        if (blank($email)) {
            return false;
        }

        $application->loadMissing('jobPost.employerProfile.user');

        try {
            // An account holder is notified as that user; an added or imported
            // applicant only has the address on the application.
            $application->candidate !== null
                ? $application->candidate->notify($notification)
                : Notification::route('mail', $email)->notify($notification);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function emailFor(Application $application): ?string
    {
        return $application->applicant_email ?: $application->candidate?->email;
    }
}
