<?php

namespace App\Domains\Shared\Http\Controllers;

use App\Domains\Jobs\Mail\ItJobsDigest;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Shared\Mail\JobAlertDigest;
use App\Domains\Shared\Mail\SubscriptionConfirmed;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Services\JobAlertMatcher;
use Illuminate\Http\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Local-only: shows each email in the browser, filled with real recent jobs,
 * so the templates can be looked at without sending anything.
 *
 *   /_preview/email            the list
 *   /_preview/email/{name}     the HTML mail; add ?text=1 for the plain-text part
 *
 * The route exists only when APP_ENV is local (see routes/web.php). Nothing is
 * sent and nothing is saved: the subscriber is a made-up one.
 */
class EmailPreviewController extends Controller
{
    private const MAILS = [
        'job-digest' => 'Job alert (the digest subscribers get)',
        'job-digest-single' => 'Job alert with a single job',
        'subscription-confirmed' => 'Welcome mail after subscribing',
        'subscription-updated' => 'Confirmation after changing preferences',
        'tech-jobs' => 'Technology jobs forward',
        'notification' => 'Account notification (application update, contact request)',
    ];

    public function __invoke(Request $request, JobAlertMatcher $matcher, ?string $name = null): Response
    {
        // Point every link in the mail at this server, whatever the env says.
        config(['seo.frontend_url' => $request->root(), 'app.url' => $request->root()]);

        if ($name === null) {
            return response($this->index());
        }

        abort_unless(isset(self::MAILS[$name]), 404);

        if ($name === 'notification') {
            return response((string) $this->notification()->render());
        }

        $mail = $this->mailable($name, $matcher);

        if ($request->boolean('text')) {
            $content = $mail->content();

            return response(view($content->text, [...$mail->buildViewData(), ...$content->with])->render(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response($mail->render());
    }

    private function mailable(string $name, JobAlertMatcher $matcher): Mailable
    {
        $subscriber = new Subscriber([
            'channel' => Subscriber::EMAIL,
            'contact' => 'you@example.com',
            'topic' => Subscriber::TOPIC_JOBS,
            'token' => 'preview',
            'categories' => [CategoryTaxonomy::TECHNOLOGY, 'accounting-finance', 'engineering'],
            'frequency' => Subscriber::WEEKLY,
        ]);

        // The last week of matches, as a weekly digest would carry.
        $matching = $matcher->query($subscriber, now()->subDays(7));
        $jobs = $this->orAnyJobs((clone $matching)->limit(6)->get(), 6);
        $total = max((clone $matching)->count(), $jobs->count());

        return match ($name) {
            'job-digest' => new JobAlertDigest($subscriber, $jobs, $total, $matcher->listingUrl($subscriber), $matcher->headline($subscriber)),
            'job-digest-single' => new JobAlertDigest($subscriber, $jobs->take(1), 1, $matcher->listingUrl($subscriber), $matcher->headline($subscriber)),
            'subscription-confirmed' => new SubscriptionConfirmed($subscriber, $matcher->summary($subscriber), $total, $matcher->listingUrl($subscriber)),
            'subscription-updated' => new SubscriptionConfirmed($subscriber, $matcher->summary($subscriber), $total, $matcher->listingUrl($subscriber), updated: true),
            default => new ItJobsDigest($this->orAnyJobs(
                Job::query()->published()->with(['company', 'category'])
                    ->whereHas('category', fn ($q) => $q->where('slug', CategoryTaxonomy::TECHNOLOGY))
                    ->latest('published_at')->limit(4)->get(),
                4,
            )),
        };
    }

    /**
     * The given jobs, or the newest jobs of any kind when there are none yet.
     *
     * @param  Collection<int, Job>  $jobs
     * @return Collection<int, Job>
     */
    private function orAnyJobs(Collection $jobs, int $limit): Collection
    {
        return $jobs->isNotEmpty()
            ? $jobs
            : Job::query()->published()->with(['company', 'category'])->latest('published_at')->limit($limit)->get();
    }

    private function notification(): MailMessage
    {
        return (new MailMessage)
            ->subject('Update on your application')
            ->greeting('Hello Rudo,')
            ->line('The status of your application for Backend Developer at Acme Holdings is now: shortlisted.')
            ->line('The employer may contact you directly about the next step.')
            ->action('View my applications', url('/talent/register'))
            ->line('Good luck with the next stage.');
    }

    private function index(): string
    {
        $links = '';
        foreach (self::MAILS as $name => $label) {
            $url = e(url('/_preview/email/'.$name));
            $text = $name === 'notification' ? '' : ' <a href="'.$url.'?text=1" style="color:#5a6b85;font-size:13px">plain text</a>';
            $links .= '<li style="margin:0 0 12px"><a href="'.$url.'" style="color:#0d7a6f;font-weight:700">'.e($label).'</a>'.$text.'</li>';
        }

        return '<!doctype html><meta charset="utf-8"><title>Email previews</title>'
            .'<body style="font-family:system-ui,sans-serif;max-width:560px;margin:48px auto;padding:0 20px;color:#0a1930">'
            .'<h1 style="font-size:22px">Email previews</h1>'
            .'<p style="color:#5a6b85">Local only. Filled with recent jobs from this database; nothing is sent.</p>'
            .'<ul style="padding-left:18px">'.$links.'</ul></body>';
    }
}
