<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Exceptions\ForbiddenException;
use App\Domains\Monetization\Http\Requests\StorePaymentRequest;
use App\Domains\Monetization\Http\Resources\PaymentResource;
use App\Domains\Monetization\Models\Payment;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — the payer's side of the manual payment workflow (Module 10). A user
 * submits a payment as `pending`; an admin confirms it elsewhere
 * (Admin\PaymentController) which fulfils the purchase. Status is never
 * client-settable.
 */
class PaymentController extends Controller
{
    /** GET /api/payments — the authenticated user's own payments. */
    public function index(Request $request): JsonResponse
    {
        $payments = Payment::where('user_id', $request->user()->id)
            ->latest()
            ->paginate(min((int) $request->query('per_page', 15), 50));

        return ApiResponse::paginated($payments, PaymentResource::collection($payments));
    }

    /** POST /api/payments — submit a manual payment for confirmation. */
    public function store(StorePaymentRequest $request): JsonResponse
    {
        $data = $request->validated();

        $payment = Payment::create([
            'user_id' => $request->user()->id,
            'purpose' => $data['purpose'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? config('monetization.currency'),
            'payable_type' => $data['payable_type'] ?? null,
            'payable_id' => $data['payable_id'] ?? null,
            'metadata' => $data['metadata'] ?? null,
            'status' => PaymentStatus::Pending->value, // never trust a client-set status
        ]);

        return ApiResponse::success(new PaymentResource($payment), status: 201);
    }

    /** GET /api/payments/{payment} — show one of the user's own payments. */
    public function show(Request $request, Payment $payment): JsonResponse
    {
        if ($payment->user_id !== $request->user()->id) {
            throw new ForbiddenException('This payment is not yours.');
        }

        return ApiResponse::success(new PaymentResource($payment));
    }
}
