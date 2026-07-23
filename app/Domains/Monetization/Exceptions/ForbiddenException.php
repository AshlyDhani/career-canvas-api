<?php

namespace App\Domains\Monetization\Exceptions;

use App\Domains\Shared\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Stream D authorization failure that renders as the shared FORBIDDEN envelope.
 * A self-rendering exception (like Stream C's) because Laravel rewraps its own
 * AuthorizationException into a generic HttpException before the shared handler runs.
 */
class ForbiddenException extends Exception
{
    public function __construct(string $message = 'This action is unauthorized.')
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        return ApiResponse::error('FORBIDDEN', $this->getMessage(), status: 403);
    }
}
