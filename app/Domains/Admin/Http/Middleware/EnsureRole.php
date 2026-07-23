<?php

namespace App\Domains\Admin\Http\Middleware;

use App\Domains\Shared\Enums\Role;
use App\Domains\Shared\Support\ApiResponse;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stream D role gate. Referenced by class-string only from routes/monetization.php
 * and routes/admin.php (e.g. EnsureRole::class.':admin') so it never touches
 * shared middleware registration (docs/BACKEND_PLAN.md §3). Admins pass every
 * role check.
 *
 * A Stream-D-owned copy of the same pattern Stream C uses, kept in this stream's
 * domain so Stream D stays self-contained. Returns the shared FORBIDDEN envelope
 * directly rather than throwing (Laravel would otherwise rewrap an
 * AuthorizationException into a generic HTTP_ERROR before the shared handler runs).
 *
 * Usage: ->middleware(['auth:sanctum', EnsureRole::class.':admin'])
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        if ($user === null) {
            throw new AuthenticationException;
        }

        if ($user->role !== Role::Admin && $user->role->value !== $role) {
            return ApiResponse::error('FORBIDDEN', "This action requires the {$role} role.", status: 403);
        }

        return $next($request);
    }
}
