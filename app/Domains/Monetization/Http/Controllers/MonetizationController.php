<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Admin\Services\AnalyticsRecorder;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Http\Requests\StoreCvWritingLeadRequest;
use App\Domains\Monetization\Models\Payment;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — the odds and ends of Module 10: the public price book, the
 * CV-writing service lead capture, and a candidate's unlocked premium CV
 * templates. Kept together because none warrants its own controller.
 */
class MonetizationController extends Controller
{
    public function __construct(private readonly AnalyticsRecorder $analytics) {}

    /** GET /api/monetization/pricing — the public price book (from config). */
    public function pricing(): JsonResponse
    {
        return ApiResponse::success([
            'currency' => config('monetization.currency'),
            'prices' => config('monetization.prices'),
            'credit_costs' => config('monetization.credit_costs'),
            'durations' => config('monetization.durations'),
        ]);
    }

    /**
     * POST /api/cv-writing-leads — public lead capture for the paid CV-writing
     * service. Recorded as a `cv_writing_lead` analytics event (a conversion).
     */
    public function storeCvWritingLead(StoreCvWritingLeadRequest $request): JsonResponse
    {
        $data = $request->validated();

        $this->analytics->record(
            'cv_writing_lead',
            $data['hub'] ?? null,
            $request->user()?->id,
            null,
            null,
            [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'message' => $data['message'] ?? null,
            ],
        );

        return ApiResponse::success(
            ['message' => 'Thanks — our CV-writing team will be in touch.'],
            status: 201,
        );
    }

    /**
     * GET /api/me/premium-templates — cv_template ids the authenticated user has
     * unlocked via a confirmed premium_template payment. Entitlement lives in the
     * payments ledger, so no extra table is needed.
     */
    public function premiumTemplates(Request $request): JsonResponse
    {
        $templateIds = Payment::where('user_id', $request->user()->id)
            ->where('purpose', PaymentPurpose::PremiumTemplate->value)
            ->where('status', PaymentStatus::Confirmed->value)
            ->where('payable_type', 'cv_template')
            ->whereNotNull('payable_id')
            ->pluck('payable_id')
            ->unique()
            ->values();

        return ApiResponse::success(['template_ids' => $templateIds]);
    }
}
