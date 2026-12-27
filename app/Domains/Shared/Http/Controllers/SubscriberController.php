<?php

namespace App\Domains\Shared\Http\Controllers;

use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Services\JobAlertMatcher;
use App\Domains\Shared\Services\JobAlertSender;
use App\Domains\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Public job alerts (email and WhatsApp), no account needed.
 *
 *   POST  /api/subscribers                       subscribe, or change an existing alert
 *   GET   /api/subscribers/{token}               the alert behind a manage link
 *   PATCH /api/subscribers/{token}               change what it sends
 *   POST  /api/subscribers/{token}/unsubscribe   stop it
 *
 * The token (from the links in every message) is the only credential, so it is
 * never returned by the subscribe call: whoever types an address into the form
 * does not get the key to that address's alert.
 */
class SubscriberController extends Controller
{
    /** Seconds between two confirmation mails to the same address. */
    private const CONFIRMATION_COOLDOWN = 300;

    public function __construct(private readonly JobAlertMatcher $matcher) {}

    /** POST /api/subscribers. Idempotent: subscribing again updates the same alert and switches it back on. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(Subscriber::CHANNELS)],
            'email' => ['required_if:channel,email', 'nullable', 'email', 'max:255'],
            'phone' => ['required_if:channel,whatsapp', 'nullable', 'string', 'max:32'],
            'topic' => ['nullable', Rule::in(Subscriber::TOPICS)],
            // The old footer box sent one hub; it is folded into `hubs`.
            'hub' => ['nullable', Rule::in(Hubs::slugs())],
            ...$this->preferenceRules(),
        ], $this->messages());

        $contact = Subscriber::normalizeContact($data['channel'], (string) ($data['channel'] === Subscriber::EMAIL ? $data['email'] : $data['phone']));

        if ($data['channel'] === Subscriber::WHATSAPP && ! Subscriber::validContact(Subscriber::WHATSAPP, $contact)) {
            return ApiResponse::error('VALIDATION_ERROR', 'Enter a valid WhatsApp number, e.g. +263 77 123 4567.', ['phone' => ['Enter a valid WhatsApp number, e.g. +263 77 123 4567.']], 422);
        }

        $subscriber = Subscriber::firstOrNew([
            'channel' => $data['channel'],
            'contact' => $contact,
            'topic' => $data['topic'] ?? Subscriber::TOPIC_JOBS,
        ]);
        $existing = $subscriber->exists && $subscriber->is_active;

        $hubs = $data['hubs'] ?? (isset($data['hub']) ? [$data['hub']] : []);

        $subscriber->token ??= Str::random(40);
        $subscriber->source ??= Subscriber::SOURCE_SITE;
        $subscriber->fill([
            'hub' => null,
            'hubs' => Subscriber::slugList($hubs),
            'categories' => Subscriber::slugList($data['categories'] ?? []),
            'locations' => Subscriber::slugList($data['locations'] ?? []),
            'frequency' => $data['frequency'] ?? ($subscriber->exists ? $subscriber->frequency : Subscriber::WEEKLY),
            'is_active' => true,
            'unsubscribed_at' => null,
        ])->save();

        $this->confirm($subscriber, updated: $existing);

        return ApiResponse::success(['subscribed' => true], status: 201);
    }

    /** GET /api/subscribers/{token} */
    public function show(string $token): JsonResponse
    {
        $subscriber = $this->find($token);

        return $subscriber === null ? $this->unknown() : ApiResponse::success($this->present($subscriber));
    }

    /** PATCH /api/subscribers/{token}. Saving also switches a stopped alert back on. */
    public function update(Request $request, string $token): JsonResponse
    {
        $subscriber = $this->find($token);
        if ($subscriber === null) {
            return $this->unknown();
        }

        $data = $request->validate($this->preferenceRules(), $this->messages());

        foreach (['hubs', 'categories', 'locations'] as $list) {
            if (array_key_exists($list, $data)) {
                $subscriber->{$list} = Subscriber::slugList($data[$list]);
            }
        }

        $subscriber->fill([
            'frequency' => $data['frequency'] ?? $subscriber->frequency,
            'is_active' => true,
            'unsubscribed_at' => null,
        ])->save();

        $this->confirm($subscriber, updated: true);

        return ApiResponse::success($this->present($subscriber));
    }

    /**
     * POST /api/subscribers/{token}/unsubscribe. Also the one-click target named
     * in the List-Unsubscribe header of every alert mail.
     */
    public function unsubscribe(string $token): JsonResponse
    {
        Subscriber::where('token', $token)->update(['is_active' => false, 'unsubscribed_at' => now()]);

        // Same answer for unknown tokens so tokens cannot be probed.
        return ApiResponse::success(['unsubscribed' => true]);
    }

    /**
     * Rules for the preference lists. Each list is checked as a whole, so a bad
     * value is reported under the list's own name (`categories`), which is what
     * the forms show next to the field.
     *
     * @return array<string, array<int, mixed>>
     */
    private function preferenceRules(): array
    {
        return [
            'hubs' => ['sometimes', 'nullable', 'array', 'max:10', $this->within(
                fn (array $values) => array_diff($values, Hubs::slugs()) === [],
                'Choose from Zimbabwe, Remote and Cruise Ship.',
            )],
            'categories' => ['sometimes', 'nullable', 'array', 'max:60', $this->within(
                fn (array $values) => array_diff($values, CategoryTaxonomy::slugs()) === [],
                'One of the chosen categories is not on our list.',
            )],
            'locations' => ['sometimes', 'nullable', 'array', 'max:30', $this->within(
                fn (array $values) => Location::query()->whereIn('slug', $values)->count() === count($values),
                'One of the chosen cities is not on our list.',
            )],
            'frequency' => ['sometimes', 'nullable', Rule::in(Subscriber::FREQUENCIES)],
        ];
    }

    /**
     * A rule passing when every (distinct) value of a list satisfies $allowed.
     *
     * @param  Closure(list<string>): bool  $allowed
     */
    private function within(Closure $allowed, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($allowed, $message): void {
            $values = is_array($value) ? $value : [];

            foreach ($values as $item) {
                if (! is_string($item)) {
                    $fail($message);

                    return;
                }
            }

            $values = array_values(array_unique($values));

            if ($values !== [] && ! $allowed($values)) {
                $fail($message);
            }
        };
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return ['frequency.in' => 'Choose daily or weekly.'];
    }

    private function find(string $token): ?Subscriber
    {
        return Subscriber::where('token', $token)->first();
    }

    private function unknown(): JsonResponse
    {
        return ApiResponse::error('NOT_FOUND', 'This alert link is not valid any more.', status: 404);
    }

    /**
     * What the manage page shows. The contact is masked: the link may have been
     * forwarded, and the page never needs the full address.
     *
     * @return array<string, mixed>
     */
    private function present(Subscriber $subscriber): array
    {
        return [
            'channel' => $subscriber->channel,
            'contact' => $subscriber->maskedContact(),
            'topic' => $subscriber->topic,
            'is_active' => $subscriber->is_active,
            'hubs' => $subscriber->hubs ?? [],
            'categories' => $subscriber->categories ?? [],
            'locations' => $subscriber->locations ?? [],
            // slug => name, so the page can label a chosen city that has no live jobs today.
            'location_names' => (object) Location::query()->whereIn('slug', $subscriber->locations ?? [])->pluck('name', 'slug')->all(),
            'frequency' => $subscriber->frequency,
            'summary' => $this->matcher->summary($subscriber),
            'matching' => $subscriber->topic === Subscriber::TOPIC_JOBS ? $this->matcher->query($subscriber)->count() : 0,
            'listing_url' => $this->matcher->listingUrl($subscriber),
        ];
    }

    /**
     * Email the subscriber their choices, once the response has gone out so the
     * form never waits on the mail server. A failure here must not undo the
     * subscription, and one address gets at most one of these every few minutes
     * however often the form is submitted with it.
     */
    private function confirm(Subscriber $subscriber, bool $updated): void
    {
        if ($subscriber->channel !== Subscriber::EMAIL || $subscriber->topic !== Subscriber::TOPIC_JOBS) {
            return;
        }

        if (! RateLimiter::attempt('subscriber-confirmation:'.$subscriber->id, 1, fn () => true, self::CONFIRMATION_COOLDOWN)) {
            return;
        }

        defer(function () use ($subscriber, $updated) {
            $sender = app(JobAlertSender::class);
            $mail = $sender->welcomePreview($subscriber, $updated);
            $subject = $mail->envelope()->subject;

            try {
                Mail::to($subscriber->contact)->send($mail);
                $sender->record($subscriber, SubscriberDelivery::WELCOME, SubscriberDelivery::SENT, $subject);
            } catch (Throwable $e) {
                Log::warning('Subscription confirmation mail failed: '.$e->getMessage());
                $sender->record($subscriber, SubscriberDelivery::WELCOME, SubscriberDelivery::FAILED, $subject, error: $e->getMessage());
            }
        });
    }
}
