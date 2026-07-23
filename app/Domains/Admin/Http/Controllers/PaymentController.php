<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Http\Requests\ConfirmPaymentRequest;
use App\Domains\Monetization\Http\Resources\PaymentResource;
use App\Domains\Monetization\Models\Payment;
use App\Domains\Monetization\Services\PaymentFulfillment;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — the admin side of the manual payment workflow (Module 10 + 12).
 * Confirming a payment stamps it and fulfils the purchase (PaymentFulfillment);
 * every decision is written to the admin_actions audit log. Only a PENDING
 * payment can be confirmed or rejected — the transition is one-way.
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentFulfillment $fulfillment,
        private readonly AdminAudit $audit,
    ) {}

    /** GET /api/admin/payments?status=pending — the confirmation worklist. */
    public function index(Request $request): JsonResponse
    {
        $query = Payment::latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $payments = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return ApiResponse::paginated($payments, PaymentResource::collection($payments));
    }

    /** POST /api/admin/payments/{payment}/confirm — confirm + fulfil. */
    public function confirm(ConfirmPaymentRequest $request, Payment $payment): JsonResponse
    {
        if (! $payment->isPending()) {
            return ApiResponse::error('INVALID_STATE', 'Only a pending payment can be confirmed.', status: 422);
        }

        $payment->update([
            'status' => PaymentStatus::Confirmed->value,
            'confirmed_by' => $request->user()->id,
            'confirmed_at' => now(),
            'admin_note' => $request->validated()['admin_note'] ?? null,
        ]);

        // Fulfilment: grant credits, activate placement, unlock access, etc.
        $this->fulfillment->fulfil($payment);

        $this->audit->record($request->user(), 'confirm_payment', $payment, metadata: [
            'purpose' => $payment->purpose->value,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
        ]);

        return ApiResponse::success(new PaymentResource($payment->fresh()));
    }

    /** POST /api/admin/payments/{payment}/reject — reject without fulfilment. */
    public function reject(ConfirmPaymentRequest $request, Payment $payment): JsonResponse
    {
        if (! $payment->isPending()) {
            return ApiResponse::error('INVALID_STATE', 'Only a pending payment can be rejected.', status: 422);
        }

        $payment->update([
            'status' => PaymentStatus::Rejected->value,
            'confirmed_by' => $request->user()->id,
            'confirmed_at' => now(),
            'admin_note' => $request->validated()['admin_note'] ?? null,
        ]);

        $this->audit->record($request->user(), 'reject_payment', $payment);

        return ApiResponse::success(new PaymentResource($payment->fresh()));
    }
}
