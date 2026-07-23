<?php

namespace App\Domains\Aggregation\Http\Middleware;

use App\Domains\Shared\Enums\Role;
use App\Domains\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin gate for A2's source-management endpoints. Referenced by class-string
 * only from routes/jobs.php (EnsureAdmin::class), so it never touches shared
 * middleware registration — the same pattern Stream C uses for EnsureRole
 * (docs/BACKEND_PLAN.md §3).
 *
 * Returns the shared FORBIDDEN envelope directly rather than throwing an
 * AuthorizationException, which Laravel's prepareException would otherwise
 * rewrap as a generic HTTP_ERROR before the shared handler can label it.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new AuthenticationException;
        }

        if ($user->role !== Role::Admin) {
            return ApiResponse::error('FORBIDDEN', 'This action requires the admin role.', status: 403);
        }

        return $next($request);
    }
}
