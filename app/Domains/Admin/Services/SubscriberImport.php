<?php

namespace App\Domains\Admin\Services;

use App\Domains\Shared\Models\Subscriber;
use Illuminate\Support\Str;

/**
 * Adds a pasted list of email addresses or WhatsApp numbers to the job-alert
 * list (Admin, Subscribers, "Import a list").
 *
 * Someone already on the list is left exactly as they are. That includes
 * people who unsubscribed: an import never switches them back on.
 */
class SubscriberImport
{
    /** Most contacts taken from one paste. */
    public const LIMIT = 5000;

    /**
     * Split a pasted block into clean contacts. One per line, or separated by
     * commas or semicolons; "Name <address>" and quoted cells (a column copied
     * from a spreadsheet) are understood.
     *
     * @return array{valid: list<string>, invalid: list<string>}
     */
    public function parse(string $text, string $channel): array
    {
        $valid = [];
        $invalid = [];

        foreach (preg_split('/[\r\n,;\t]+/', $text) ?: [] as $piece) {
            $piece = trim($piece, " \t\"'");

            if ($piece === '') {
                continue;
            }

            // "Rudo Moyo <rudo@example.com>"
            if ($channel === Subscriber::EMAIL && preg_match('/<([^>]+)>/', $piece, $match)) {
                $piece = $match[1];
            }

            $contact = Subscriber::normalizeContact($channel, $piece);

            if (Subscriber::validContact($channel, $contact)) {
                $valid[$contact] = true;
            } elseif (! in_array(Str::lower($piece), ['email', 'e-mail', 'phone', 'number', 'whatsapp', 'contact', 'name'], true)) {
                // A heading row copied along with the column is not an error.
                $invalid[] = Str::limit($piece, 60);
            }

            if (count($valid) >= self::LIMIT) {
                break;
            }
        }

        return ['valid' => array_map('strval', array_keys($valid)), 'invalid' => $invalid];
    }

    /**
     * @param  array{frequency?: ?string, hubs?: ?array, categories?: ?array, locations?: ?array}  $preferences
     * @return array{added: int, existing: int, unsubscribed: int, invalid: list<string>}
     */
    public function import(string $text, string $channel, array $preferences = []): array
    {
        $parsed = $this->parse($text, $channel);
        $result = ['added' => 0, 'existing' => 0, 'unsubscribed' => 0, 'invalid' => $parsed['invalid']];

        foreach (array_chunk($parsed['valid'], 500) as $contacts) {
            $known = Subscriber::query()
                ->where('channel', $channel)
                ->where('topic', Subscriber::TOPIC_JOBS)
                ->whereIn('contact', $contacts)
                ->pluck('is_active', 'contact');

            foreach ($contacts as $contact) {
                if ($known->has($contact)) {
                    $result[$known[$contact] ? 'existing' : 'unsubscribed']++;

                    continue;
                }

                Subscriber::create([
                    'channel' => $channel,
                    'contact' => $contact,
                    'topic' => Subscriber::TOPIC_JOBS,
                    'token' => Str::random(40),
                    'frequency' => in_array($preferences['frequency'] ?? null, Subscriber::FREQUENCIES, true) ? $preferences['frequency'] : Subscriber::WEEKLY,
                    'hubs' => Subscriber::slugList($preferences['hubs'] ?? null),
                    'categories' => Subscriber::slugList($preferences['categories'] ?? null),
                    'locations' => Subscriber::slugList($preferences['locations'] ?? null),
                    'is_active' => true,
                    'source' => Subscriber::SOURCE_IMPORT,
                ]);

                $result['added']++;
            }
        }

        return $result;
    }
}
