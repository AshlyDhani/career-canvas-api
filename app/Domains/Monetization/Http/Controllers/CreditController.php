<?php

namespace App\Domains\Monetization\Http\Controllers;

use App\Domains\Monetization\Http\Resources\CreditResource;
use App\Domains\Monetization\Models\Credit;
use App\Domains\Monetization\Services\CreditLedger;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — the employer's credit wallet (Module 10). Read-only: balances change
 * only through confirmed payments (top-ups), spends (featuring, contact access),
 * or admin grants.
 */
class CreditController extends Controller
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /** GET /api/employer/credits — current balance for the acting employer. */
    public function balance(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'balance' => $this->ledger->balance($request->user()),
        ]);
    }

    /** GET /api/employer/credits/ledger — the employer's credit history. */
    public function ledger(Request $request): JsonResponse
    {
        $entries = Credit::where('user_id', $request->user()->id)
            ->latest('id')
            ->paginate(min((int) $request->query('per_page', 15), 50));

        return ApiResponse::paginated($entries, CreditResource::collection($entries));
    }
}
