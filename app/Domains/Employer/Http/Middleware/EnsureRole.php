<?php

namespace App\Domains\Employer\Http\Middleware;

use App\Domains\Shared\Enums\Role;
use App\Domains\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role gate for Stream C routes. Referenced by class-string only from
 * routes/employer.php (e.g. EnsureRole::class.':employer') so it never touches
 * shared middleware registration. Admins pass every role check.
 *
 * Returns the shared FORBIDDEN envelope directly rather than throwing an
 * AuthorizationException — Laravel's prepareException would otherwise rewrap
 * that as a generic HTTP_ERROR before the shared handler can label it.
 *
 * Usage: ->middleware(['auth:sanctum', EnsureRole::class.':employer'])
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        if ($user === null) {
            // Defer to the shared handler's UNAUTHENTICATED mapping (401).
            throw new AuthenticationException;
        }

        // Admins may act across roles; otherwise the role must match exactly.
        if ($user->role !== Role::Admin && $user->role->value !== $role) {
            return ApiResponse::error('FORBIDDEN', "This action requires the {$role} role.", status: 403);
        }

        return $next($request);
    }
}
