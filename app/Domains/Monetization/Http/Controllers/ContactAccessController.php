<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Employer\Enums\UnlockStatus;
use App\Domains\Employer\Models\ContactUnlockRequest;
use App\Domains\Monetization\Enums\ContactAccessStatus;
use App\Domains\Monetization\Enums\CreditReason;
use App\Domains\Monetization\Enums\PaymentPurpose;
use App\Domains\Monetization\Enums\PaymentStatus;
use App\Domains\Monetization\Http\Requests\StoreContactAccessRequest;
use App\Domains\Monetization\Http\Resources\ContactAccessPurchaseResource;
use App\Domains\Monetization\Http\Resources\PaymentResource;
use App\Domains\Monetization\Models\ContactAccessPurchase;
use App\Domains\Monetization\Models\Payment;
use App\Domains\Monetization\Services\CreditLedger;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — contact-access purchases (Module 10): the paid half of Stream C's
 * consent gate. An employer can ONLY buy access once the candidate has accepted
 * their Stream C contact-unlock request (CONSENT). Paying never substitutes for
 * consent — both gates must be open before contact is revealed (revelation
 * itself stays in Stream C's resource).
 */
class ContactAccessController extends Controller
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /** GET /api/employer/contact-access — the employer's own purchases. */
    public function index(Request $request): JsonResponse
    {
        $purchases = ContactAccessPurchase::where('user_id', $request->user()->id)
            ->latest()
            ->paginate(min((int) $request->query('per_page', 15), 50));

        return ApiResponse::paginated($purchases, ContactAccessPurchaseResource::collection($purchases));
    }

    /**
     * POST /api/employer/contact-access — buy access to a consenting candidate.
     * `pay_with=credits` activates immediately; `pay_with=payment` opens a pending
     * manual payment that activates on admin confirmation.
     */
    public function store(StoreContactAccessRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $candidateId = (int) $data['candidate_user_id'];

        $consent = $this->acceptedUnlock($user->id, $candidateId);

        if ($consent === null) {
            return ApiResponse::error(
                'CONSENT_REQUIRED',
                'The candidate has not accepted your contact-unlock request yet.',
                status: 422,
            );
        }

        $price = (int) config('monetization.prices.contact_access');
        $creditCost = (int) config('monetization.credit_costs.contact_access');
        $days = (int) config('monetization.durations.contact_access_days');

        if ($data['pay_with'] === 'credits') {
            // Debit first — throws INSUFFICIENT_CREDITS (422) before recording access.
            $this->ledger->spend($user, $creditCost, CreditReason::ContactAccess, "Contact access to candidate #{$candidateId}", 'candidate_user', $candidateId);

            $purchase = ContactAccessPurchase::updateOrCreate(
                ['user_id' => $user->id, 'candidate_user_id' => $candidateId],
                [
                    'contact_unlock_request_id' => $consent->id,
                    'credits_spent' => $creditCost,
                    'amount' => null,
                    'currency' => null,
                    'payment_id' => null,
                    'status' => ContactAccessStatus::Active->value,
                    'activated_at' => now(),
                    'expires_at' => now()->addDays($days),
                ],
            );

            return ApiResponse::success(new ContactAccessPurchaseResource($purchase), status: 201);
        }

        // pay_with = payment → pending manual payment + pending purchase.
        $payment = Payment::create([
            'user_id' => $user->id,
            'purpose' => PaymentPurpose::ContactAccess->value,
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'amount' => $price,
            'currency' => config('monetization.currency'),
            'payable_type' => 'candidate_user',
            'payable_id' => $candidateId,
            'status' => PaymentStatus::Pending->value,
            'metadata' => ['candidate_user_id' => $candidateId],
        ]);

        $purchase = ContactAccessPurchase::updateOrCreate(
            ['user_id' => $user->id, 'candidate_user_id' => $candidateId],
            [
                'contact_unlock_request_id' => $consent->id,
                'payment_id' => $payment->id,
                'credits_spent' => null,
                'amount' => $price,
                'currency' => config('monetization.currency'),
                'status' => ContactAccessStatus::Pending->value,
                'activated_at' => null,
                'expires_at' => null,
            ],
        );

        return ApiResponse::success([
            'payment' => new PaymentResource($payment),
            'purchase' => new ContactAccessPurchaseResource($purchase),
        ], status: 201);
    }

    /** The employer's accepted Stream C unlock for this candidate, or null. */
    private function acceptedUnlock(int $employerUserId, int $candidateUserId): ?ContactUnlockRequest
    {
        return ContactUnlockRequest::query()
            ->whereHas('employerProfile', fn ($q) => $q->where('user_id', $employerUserId))
            ->where('candidate_user_id', $candidateUserId)
            ->where('status', UnlockStatus::Accepted->value)
            ->first();
    }
}
