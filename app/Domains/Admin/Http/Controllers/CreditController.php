<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Monetization\Enums\CreditReason;
use App\Domains\Monetization\Http\Requests\GrantCreditRequest;
use App\Domains\Monetization\Http\Resources\CreditResource;
use App\Domains\Monetization\Services\CreditLedger;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Stream D — admin credit management (Module 12). Issues complimentary credits to
 * an employer through the ledger (keeps balance_after authoritative) and audits it.
 */
class CreditController extends Controller
{
    public function __construct(
        private readonly CreditLedger $ledger,
        private readonly AdminAudit $audit,
    ) {}

    /** POST /api/admin/credits/grant — grant credits to an employer. */
    public function grant(GrantCreditRequest $request): JsonResponse
    {
        $data = $request->validated();
        $employer = User::findOrFail($data['user_id']);

        $entry = $this->ledger->grant(
            $employer,
            (int) $data['amount'],
            CreditReason::AdminGrant,
            $data['note'] ?? 'Admin grant',
        );

        $this->audit->record($request->user(), 'grant_credits', $employer, $data['note'] ?? null, [
            'amount' => (int) $data['amount'],
            'balance_after' => $entry->balance_after,
        ]);

        return ApiResponse::success(new CreditResource($entry), status: 201);
    }
}
