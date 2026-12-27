<?php

namespace App\Domains\Shared\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Models\Subscriber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends job alerts over the WhatsApp Business Cloud API (Meta Graph API).
 *
 * A business may only start a conversation with an APPROVED message template,
 * so an alert is a template message with four body variables:
 *
 *   {{1}}  how many new jobs match, e.g. "5"
 *   {{2}}  the job titles on one line, e.g. "Accountant at Acme | Driver | ..."
 *   {{3}}  the link that lists them all
 *   {{4}}  the subscriber's own link to change or stop the alert
 *
 * Meta rejects a variable holding a line break, a tab or more than four spaces
 * in a row, so every value is flattened to a single line first.
 *
 * Off until WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_TEMPLATE are
 * set (config/services.php). While it is off, WhatsApp subscribers are simply
 * kept on the list.
 */
class WhatsAppSender
{
    /** Room left for the titles inside Meta's 1024-character body limit. */
    private const TITLES_LIMIT = 600;

    public function configured(): bool
    {
        return filled(config('services.whatsapp.token'))
            && filled(config('services.whatsapp.phone_number_id'))
            && filled(config('services.whatsapp.template'));
    }

    /**
     * @param  Collection<int, Job>  $jobs  the jobs to name, newest first
     * @param  int  $total  how many jobs match in all (may exceed $jobs)
     *
     * @throws RuntimeException when the API refuses the message
     */
    public function sendJobAlert(Subscriber $subscriber, Collection $jobs, int $total, string $url): void
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp is not configured.');
        }

        $response = Http::withToken((string) config('services.whatsapp.token'))
            ->acceptJson()
            ->timeout(15)
            ->post($this->endpoint(), [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                // The API takes the number in international format without the plus.
                'to' => ltrim($subscriber->contact, '+'),
                'type' => 'template',
                'template' => [
                    'name' => (string) config('services.whatsapp.template'),
                    'language' => ['code' => (string) config('services.whatsapp.language', 'en')],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => (string) $total],
                            ['type' => 'text', 'text' => $this->titles($jobs, $total)],
                            ['type' => 'text', 'text' => $url],
                            ['type' => 'text', 'text' => $subscriber->manageUrl()],
                        ],
                    ]],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('WhatsApp API error '.$response->status().': '.Str::limit((string) $response->json('error.message', $response->body()), 200));
        }
    }

    private function endpoint(): string
    {
        return sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            trim((string) config('services.whatsapp.version', 'v23.0'), '/'),
            config('services.whatsapp.phone_number_id'),
        );
    }

    /**
     * "Title at Company | Title at Company | and 3 more", on one line.
     *
     * @param  Collection<int, Job>  $jobs
     */
    private function titles(Collection $jobs, int $total): string
    {
        $line = '';
        $named = 0;

        foreach ($jobs as $job) {
            $item = self::oneLine($job->title.($job->company?->name ? ' at '.$job->company->name : ''));
            $next = $line === '' ? $item : $line.' | '.$item;

            if (Str::length($next) > self::TITLES_LIMIT) {
                break;
            }

            $line = $next;
            $named++;
        }

        $rest = $total - $named;

        return $rest > 0 && $line !== '' ? $line.' | and '.$rest.' more' : ($line !== '' ? $line : 'New vacancies');
    }

    /** No line breaks, tabs or runs of spaces: Meta refuses them in a variable. */
    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
