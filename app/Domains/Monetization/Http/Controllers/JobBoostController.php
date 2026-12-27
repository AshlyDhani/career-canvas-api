<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Http\Controllers\Concerns\InteractsWithEmployer;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Monetization\Models\JobBoost;
use App\Domains\Monetization\Services\JobBoostSettlement;
use App\Domains\Monetization\Services\PaynowGateway;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** Employers pay (Paynow) to feature or sponsor one of their job posts. */
class JobBoostController extends Controller
{
    use InteractsWithEmployer;

    private const CURRENCY = 'USD';

    public function __construct(
        private readonly PaynowGateway $paynow,
        private readonly JobBoostSettlement $settlement,
    ) {}

    /** GET /api/employer/boost-options */
    public function options(): JsonResponse
    {
        return ApiResponse::success([
            ['tier' => 'featured', 'label' => 'Featured', 'amount' => (int) config('monetization.prices.featured_placement'), 'currency' => self::CURRENCY, 'days' => (int) config('monetization.durations.featured_days'),
                'perks' => ['Highlighted with a Featured badge', 'Ranked above standard listings', 'Pinned on the embed widget']],
            ['tier' => 'sponsored', 'label' => 'Sponsored', 'amount' => (int) config('monetization.prices.sponsored_placement'), 'currency' => self::CURRENCY, 'days' => (int) config('monetization.durations.sponsored_days'),
                'perks' => ['Everything in Featured', 'Top-of-results sponsored slot', 'Shown first in its hub']],
        ]);
    }

    /** POST /api/employer/job-posts/{jobPost}/boost */
    public function store(Request $request, JobPost $jobPost): JsonResponse
    {
        $profile = $this->employerProfile($request);
        $this->assertOwned($jobPost->employer_profile_id, $profile);

        $data = $request->validate([
            'tier' => ['required', Rule::in(['featured', 'sponsored'])],
            'method' => ['required', Rule::in(['web', 'ecocash', 'onemoney', 'innbucks'])],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);

        if (! in_array($jobPost->status, [JobPostStatus::Draft, JobPostStatus::Pending, JobPostStatus::Live], true)) {
            return ApiResponse::error('NOT_BOOSTABLE', 'Only draft, pending or live jobs can be boosted. Renew this job first.', null, 422);
        }

        $active = FeaturedPlacement::where('placeable_type', 'job_post')->where('placeable_id', $jobPost->id)
            ->where('status', 'active')->where('ends_at', '>', now())->exists();

        if ($active) {
            return ApiResponse::error('ALREADY_BOOSTED', 'This job already has an active boost.', null, 409);
        }

        if (! $this->paynow->isConfigured(self::CURRENCY)) {
            return ApiResponse::error('PAYMENTS_UNAVAILABLE', 'Online payment is not available right now. Please try again later.', null, 503);
        }

        $phone = $this->normalizePhone((string) ($data['phone'] ?? ''));

        if ($data['method'] !== 'web' && ! preg_match('/^07\d{8}$/', $phone)) {
            return ApiResponse::error('VALIDATION_ERROR', 'Enter a valid mobile number, e.g. 0771234567.', ['phone' => ['Enter a valid mobile number, e.g. 0771234567.']], 422);
        }

        $key = $data['tier'] === 'sponsored' ? 'sponsored_placement' : 'featured_placement';

        $boost = JobBoost::create([
            'public_token' => Str::random(40),
            'user_id' => $request->user()->id,
            'job_post_id' => $jobPost->id,
            'tier' => $data['tier'],
            'amount' => (int) config("monetization.prices.{$key}"), // price is ours, never the client's
            'currency' => self::CURRENCY,
            'payment_method' => $data['method'],
            'status' => JobBoost::PENDING,
        ]);

        $charge = $boost->toCharge($request->user()->email, $jobPost->title);

        try {
            $result = $data['method'] === 'web'
                ? $this->paynow->initiate($charge)
                : $this->paynow->initiateMobile($charge, $phone, $data['method']);
        } catch (Throwable $e) {
            Log::warning('Paynow boost initiation failed', ['boost' => $boost->id, 'reason' => $e->getMessage()]);
            $boost->forceFill(['status' => JobBoost::FAILED])->save();

            return ApiResponse::error('PAYMENT_FAILED', 'We could not start the payment. Please check your details and try again.', null, 502);
        }

        $boost->forceFill(['paynow_poll_url' => $result['pollurl'], 'paynow_reference' => $result['paynowreference']])->save();

        return ApiResponse::success([
            'token' => $boost->public_token,
            'status' => $boost->status,
            'method' => $boost->payment_method,
            'redirect' => $result['redirect'],
            'instructions' => $result['instructions'],
        ], status: 201);
    }

    /** GET /api/employer/boosts/{token}: status for the return banner; re-checks Paynow while pending. */
    public function show(Request $request, string $token): JsonResponse
    {
        $boost = JobBoost::where('public_token', $token)->where('user_id', $request->user()->id)->firstOrFail();
        $boost = $this->settlement->refresh($boost);

        return ApiResponse::success([
            'status' => $boost->status,
            'tier' => $boost->tier,
            'amount' => $boost->amount,
            'currency' => $boost->currency,
            'method' => $boost->payment_method,
            'job_post_id' => $boost->job_post_id,
        ]);
    }

    /** POST /api/boosts/{token}/paynow-callback: Paynow's server-to-server result. */
    public function callback(Request $request, string $token): Response
    {
        $boost = JobBoost::where('public_token', $token)->firstOrFail();
        $payload = $request->all();

        if (! $this->paynow->verifyCallback($payload, $boost->currency)) {
            return response('Invalid hash', 400);
        }

        $this->settlement->apply($boost, array_map('strval', $payload));

        return response('OK', 200);
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '263')) {
            return '0'.substr($digits, 3);
        }

        return (str_starts_with($digits, '7') && strlen($digits) === 9) ? '0'.$digits : $digits;
    }
}
