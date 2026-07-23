<?php

namespace App\Domains\Employer\Exceptions;

use App\Domains\Shared\Support\ApiResponse;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A Stream C authorization failure that renders as the shared FORBIDDEN
 * envelope. We use a self-rendering exception rather than Laravel's
 * AuthorizationException because the framework rewraps the latter into a
 * generic HttpException (→ HTTP_ERROR) before the shared handler runs.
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
