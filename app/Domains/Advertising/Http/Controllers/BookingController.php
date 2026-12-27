<?php

namespace App\Domains\Advertising\Http\Controllers;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Models\AdPackage;
use App\Domains\Advertising\Services\CampaignCheckout;
use App\Domains\Advertising\Services\CampaignMailer;
use App\Domains\Advertising\Services\CampaignSettlement;
use App\Domains\Advertising\Services\CampaignStats;
use App\Domains\Advertising\Services\MediaKit;
use App\Domains\Advertising\Support\CreativeSpec;
use App\Domains\Monetization\Services\PaynowGateway;
use App\Domains\Shared\Enums\Role;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Http\Resources\UserResource;
use App\Domains\Shared\Support\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Booking an advert from /advertise.
 *
 *   POST /api/partner-bookings                        book, upload the artwork, start the payment
 *   GET  /api/partner-bookings/{token}                where the booking stands (re-checks Paynow while unpaid)
 *   POST /api/partner-bookings/{token}/pay            start the payment again, or switch how to pay
 *   POST /api/partner-bookings/{token}/paynow-callback  Paynow's server-to-server result
 *
 * The paths say "partner", not "advert", on purpose: ad blockers stop requests
 * by that word, and a client must be able to book with one switched on.
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly CampaignCheckout $checkout,
        private readonly CampaignSettlement $settlement,
        private readonly CampaignMailer $mailer,
        private readonly PaynowGateway $paynow,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $signedIn = $request->user('sanctum');
        $signedIn = $signedIn instanceof User ? $signedIn : null;

        $data = $request->validate([
            'package' => ['required', 'string', 'max:40'],
            'days' => ['required', 'integer', 'min:1'],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.CampaignStats::today(), 'before_or_equal:'.now()->addDays((int) config('advertising.max_lead_days', 90))->toDateString()],

            'company' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:120'],
            'email' => [$signedIn ? 'nullable' : 'required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => [$signedIn ? 'nullable' : 'required', 'string', 'max:255'],

            'target_url' => ['required', 'url:http,https', 'max:1000'],
            'headline' => ['nullable', 'string', 'max:'.CreativeSpec::HEADLINE_MAX],
            'body' => ['nullable', 'string', 'max:'.CreativeSpec::BODY_MAX],
            'cta' => ['nullable', 'string', 'max:'.CreativeSpec::CTA_MAX],
            'alt_text' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'image' => $this->imageRules(),
            'narrow_image' => $this->imageRules(),

            'method' => ['required', Rule::in(array_keys(AdCampaign::METHODS))],
            'pay_phone' => ['nullable', 'string', 'max:32'],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Please confirm that your advert follows the advertising rules.',
            'target_url.url' => 'Enter the full address your advert should open, starting with https://',
            'start_date.after_or_equal' => 'The start date cannot be in the past.',
        ]);

        $package = AdPackage::query()->where('is_active', true)->where('code', $data['package'])->first();
        $days = (int) $data['days'];

        if ($package === null || $package->priceFor($days) === null) {
            throw ValidationException::withMessages(['package' => ['That package or length of run is no longer on sale. Reload the page and choose again.']]);
        }

        if ($package->isFull()) {
            throw ValidationException::withMessages(['package' => ["{$package->name} is fully booked at the moment. Choose another package, or contact us about the next opening."]]);
        }

        if ($package->kind === Promotion::KIND_CARD && blank($data['headline'] ?? null)) {
            throw ValidationException::withMessages(['headline' => ['Write the headline for your card.']]);
        }

        $payPhone = $this->payPhone($data['method'], $data['pay_phone'] ?? $data['phone'] ?? null);
        $artwork = $this->checkout->artwork($package->kind, $package->shape, [
            'image' => $request->file('image'),
            'narrow_image' => $request->file('narrow_image'),
        ]);

        // Everything checks out: only now is an account found or made.
        [$user, $session] = $this->account($signedIn, $data);
        $data['email'] = $data['email'] ?? $user->email;
        $data['phone'] = filled($data['phone'] ?? null) ? CampaignCheckout::phone($data['phone']) : null;

        $campaign = $this->checkout->book($user, $package, $days, $data, $artwork);
        $this->mailer->booked($campaign);

        $payment = ['redirect' => null, 'instructions' => null];
        $paymentError = null;

        try {
            $payment = $this->checkout->pay($campaign, $data['method'], $payPhone);
        } catch (RuntimeException $e) {
            // The booking and its artwork are kept: the status page offers to pay again.
            $paymentError = $e->getMessage();
        }

        return ApiResponse::success([
            'token' => $campaign->public_token,
            'reference' => $campaign->reference(),
            'redirect' => $payment['redirect'],
            'instructions' => $payment['instructions'],
            'payment_error' => $paymentError,
            'session' => $session,
        ], status: 201);
    }

    public function show(string $token, MediaKit $kit): JsonResponse
    {
        $campaign = $this->settlement->refresh(AdCampaign::where('public_token', $token)->firstOrFail());

        return ApiResponse::success($this->status($campaign, $kit));
    }

    public function pay(Request $request, string $token, MediaKit $kit): JsonResponse
    {
        $campaign = AdCampaign::where('public_token', $token)->firstOrFail();

        if ($campaign->isPaid() || $campaign->isCancelled()) {
            return ApiResponse::error('NOT_PAYABLE', 'This booking does not need a payment.', status: 409);
        }

        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(AdCampaign::METHODS))],
            'pay_phone' => ['nullable', 'string', 'max:32'],
        ]);

        $payPhone = $this->payPhone($data['method'], $data['pay_phone'] ?? $campaign->phone);

        try {
            $payment = $this->checkout->pay($campaign, $data['method'], $payPhone);
        } catch (RuntimeException $e) {
            return ApiResponse::error('PAYMENT_FAILED', $e->getMessage(), status: 502);
        }

        return ApiResponse::success($payment + ['booking' => $this->status($campaign->refresh(), $kit)]);
    }

    public function callback(Request $request, string $token): Response
    {
        $campaign = AdCampaign::where('public_token', $token)->firstOrFail();
        $payload = $request->all();

        if (! $this->paynow->verifyCallback($payload, $campaign->currency)) {
            return response('Invalid hash', 400);
        }

        $this->settlement->apply($campaign, array_map('strval', $payload));

        return response('OK', 200);
    }

    /**
     * Whose booking it is. Someone signed in on the site books as themselves.
     * Otherwise the email decides: a known one must come with its password, a
     * new one gets an advertiser account. The second value is the sign-in to
     * hand the browser (null when it already has one).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: User, 1: array{token: string, user: array<string, mixed>}|null}
     */
    private function account(?User $signedIn, array $data): array
    {
        if ($signedIn !== null) {
            return [$signedIn, null];
        }

        $email = mb_strtolower(trim((string) $data['email']));
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user !== null) {
            if (! Hash::check((string) $data['password'], (string) $user->password)) {
                throw ValidationException::withMessages([
                    'password' => ['An account with this email already exists. Enter its password to book with it, or use another email.'],
                ]);
            }
        } else {
            validator($data, ['password' => [Password::min(8)]])->validate();

            $user = User::create([
                'name' => $data['contact_name'],
                'email' => $email,
                'password' => $data['password'], // hashed by the model cast
                'role' => Role::Advertiser->value,
            ]);
        }

        return [$user, [
            'token' => $user->createToken('advertise')->plainTextToken,
            'user' => (new UserResource($user))->toArray(request()),
        ]];
    }

    /** The number a mobile money prompt goes to, checked; null for the other methods. */
    private function payPhone(string $method, ?string $phone): ?string
    {
        if (! in_array($method, AdCampaign::MOBILE_METHODS, true)) {
            return null;
        }

        $phone = CampaignCheckout::phone($phone);

        if (preg_match('/^07\d{8}$/', $phone) !== 1) {
            throw ValidationException::withMessages(['pay_phone' => ['Enter the mobile money number to charge, for example 0771234567.']]);
        }

        return $phone;
    }

    /** @return list<mixed> */
    private function imageRules(): array
    {
        return ['nullable', 'file', 'mimes:'.implode(',', CreativeSpec::TYPES), 'max:'.(int) config('advertising.max_upload_kb', 1024)];
    }

    /** @return array<string, mixed> */
    private function status(AdCampaign $campaign, MediaKit $kit): array
    {
        $zone = CampaignStats::zone();
        $transfer = $campaign->payment_method === AdCampaign::METHOD_TRANSFER;

        return [
            'reference' => $campaign->reference(),
            'state' => $campaign->state(),
            'state_label' => $campaign->stateLabel(),
            'package' => $campaign->package_name,
            'days' => $campaign->days,
            'amount' => $campaign->amount,
            'currency' => $campaign->currency,
            'money' => $campaign->money(),
            'method' => $campaign->payment_method,
            'payment_status' => $campaign->payment_status,
            'review_status' => $campaign->review_status,
            'review_note' => $campaign->review_status === AdCampaign::REVIEW_REJECTED ? $campaign->review_note : null,
            'requested_start' => $campaign->requested_start?->format('j F Y'),
            'starts_at' => $campaign->starts_at?->timezone($zone)->format('j F Y'),
            'ends_at' => $campaign->ends_at?->timezone($zone)->format('j F Y'),
            'can_pay' => ! $campaign->isPaid() && ! $campaign->isCancelled(),
            'online' => $this->checkout->online(),
            'transfer_details' => $transfer && ! $campaign->isPaid() ? $kit->paymentDetails() : null,
        ];
    }
}
