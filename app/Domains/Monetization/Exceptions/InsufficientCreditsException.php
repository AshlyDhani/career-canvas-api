<?php

namespace App\Domains\Monetization\Exceptions;

use App\Domains\Shared\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D — thrown when a credit spend would overdraw the balance. Self-renders
 * as a 422 in the shared envelope so callers get a stable INSUFFICIENT_CREDITS
 * code rather than a generic error.
 */
class InsufficientCreditsException extends Exception
{
    public function __construct(string $message = 'Insufficient credits for this action.')
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error('INSUFFICIENT_CREDITS', $this->getMessage(), status: 422);
    }
}
