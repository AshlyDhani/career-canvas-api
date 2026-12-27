<?php

namespace App\Domains\Admin\Services;

use App\Domains\Shared\Models\Subscriber;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Subscribers as a plain CSV, streamed row by row (no spreadsheet library, so
 * it needs no extra PHP extension and stays flat on memory).
 */
class SubscriberExport
{
    public const HEADINGS = ['Channel', 'Contact', 'Topic', 'Frequency', 'Hubs', 'Categories', 'Locations', 'Active', 'Subscribed', 'Unsubscribed', 'Last sent'];

    /** @param  Builder<Subscriber>|null  $query  Defaults to every subscriber, newest first. */
    public function download(?Builder $query = null, ?string $filename = null): StreamedResponse
    {
        $filename ??= 'subscribers-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            $this->write($out, $query);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** The whole file as a string (tests, small lists). */
    public function toCsv(?Builder $query = null): string
    {
        $out = fopen('php://temp', 'r+');
        $this->write($out, $query);
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return (string) $csv;
    }

    /** @param  resource  $out */
    private function write($out, ?Builder $query): void
    {
        // UTF-8 byte order mark: Excel then reads accented characters correctly.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADINGS);

        ($query ?? Subscriber::query())
            ->orderByDesc('id')
            ->chunk(500, function ($subscribers) use ($out): void {
                foreach ($subscribers as $subscriber) {
                    fputcsv($out, array_map([$this, 'safe'], [
                        $subscriber->channel,
                        $subscriber->contact,
                        $subscriber->topic,
                        $subscriber->frequency,
                        $this->list($subscriber->hubs ?? ($subscriber->hub ? [$subscriber->hub] : null)),
                        $this->list($subscriber->categories),
                        $this->list($subscriber->locations),
                        $subscriber->is_active ? 'yes' : 'no',
                        $subscriber->created_at?->format('Y-m-d H:i'),
                        $subscriber->unsubscribed_at?->format('Y-m-d H:i'),
                        $subscriber->last_sent_at?->format('Y-m-d H:i'),
                    ]));
                }
            });
    }

    /** A preference list as one cell; nothing chosen means everything. */
    private function list(mixed $values): string
    {
        $values = array_filter((array) $values);

        return $values === [] ? 'all' : implode('; ', $values);
    }

    /**
     * Stop a spreadsheet from running a cell as a formula. A phone number such
     * as +263771234567 is left as it is.
     */
    private function safe(mixed $value): string
    {
        $value = (string) $value;

        if ($value !== '' && preg_match('/^[=@\t\r]|^[+\-](?!\d+$)/', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
