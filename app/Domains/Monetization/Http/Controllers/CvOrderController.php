<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Monetization\Models\CvOrder;
use App\Domains\Monetization\Services\CvOrderSettlement;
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

/** Guest checkout for the paid CV-writing packages, settled through Paynow. */
class CvOrderController extends Controller
{
    public function __construct(
        private readonly PaynowGateway $paynow,
        private readonly CvOrderSettlement $settlement,
    ) {}

    /** POST /api/cv-orders: create the order and start the Paynow payment. */
    public function store(Request $request): JsonResponse
    {
        $packages = (array) config('monetization.cv_packages');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'package' => ['required', Rule::in(array_keys($packages))],
            'method' => ['required', Rule::in(['web', 'ecocash', 'onemoney', 'innbucks'])],
        ]);

        $currency = 'USD';

        if (! $this->paynow->isConfigured($currency)) {
            return ApiResponse::error('PAYMENTS_UNAVAILABLE', 'Online payment is not available right now. Please try again later.', status: 503);
        }

        $phone = $this->normalizePhone((string) ($data['phone'] ?? ''));

        if ($data['method'] !== 'web' && ! preg_match('/^07\d{8}$/', $phone)) {
            return ApiResponse::error('VALIDATION_ERROR', 'Enter a valid mobile number, e.g. 0771234567.', ['phone' => ['Enter a valid mobile number, e.g. 0771234567.']], 422);
        }

        $order = CvOrder::create([
            'public_token' => Str::random(40),
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $phone ?: null,
            'package' => $data['package'],
            'amount' => (int) $packages[$data['package']], // price is ours, never the client's
            'currency' => $currency,
            'payment_method' => $data['method'],
            'status' => CvOrder::PENDING,
        ]);

        try {
            $result = $data['method'] === 'web'
                ? $this->paynow->initiate($order->toCharge())
                : $this->paynow->initiateMobile($order->toCharge(), $phone, $data['method']);
        } catch (Throwable $e) {
            Log::warning('Paynow CV order initiation failed', ['order' => $order->id, 'method' => $data['method'], 'reason' => $e->getMessage()]);
            $order->forceFill(['status' => CvOrder::FAILED])->save();

            return ApiResponse::error('PAYMENT_FAILED', 'We could not start the payment. Please check your details and try again.', status: 502);
        }

        $order->forceFill([
            'paynow_poll_url' => $result['pollurl'],
            'paynow_reference' => $result['paynowreference'],
        ])->save();

        return ApiResponse::success([
            'token' => $order->public_token,
            'status' => $order->status,
            'method' => $order->payment_method,
            'redirect' => $result['redirect'],
            'instructions' => $result['instructions'],
        ], status: 201);
    }

    /** GET /api/cv-orders/{token}: status for the return page; re-checks Paynow while pending. */
    public function show(string $token): JsonResponse
    {
        $order = $this->settlement->refresh(CvOrder::where('public_token', $token)->firstOrFail());

        return ApiResponse::success([
            'status' => $order->status,
            'package' => $order->package,
            'amount' => $order->amount,
            'currency' => $order->currency,
            'method' => $order->payment_method,
            'paid_at' => $order->paid_at?->toIso8601String(),
        ]);
    }

    /** POST /api/cv-orders/{token}/paynow-callback: Paynow's server-to-server result. */
    public function callback(Request $request, string $token): Response
    {
        $order = CvOrder::where('public_token', $token)->firstOrFail();
        $payload = $request->all();

        if (! $this->paynow->verifyCallback($payload, $order->currency)) {
            return response('Invalid hash', 400);
        }

        $this->settlement->apply($order, array_map('strval', $payload));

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
